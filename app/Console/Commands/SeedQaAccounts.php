<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * Throwaway accounts for the browser QA run (tests/e2e). Refuses to run in
 * production. One password for every QA account, taken from QA_PASSWORD.
 */
class SeedQaAccounts extends Command
{
  protected $signature = 'tica:qa-seed';

  protected $description = 'Create organizer, team, scanner, customer and admin accounts for browser tests. Never in production.';

  public function handle(): int
  {
    if (app()->environment('production')) {
      $this->error('tica:qa-seed never runs in production.');
      return self::FAILURE;
    }
    $password = (string) env('QA_PASSWORD', '');
    if (strlen($password) < 12) {
      $this->error('Set QA_PASSWORD (12+ characters) for the QA accounts.');
      return self::FAILURE;
    }
    $hash = Hash::make($password);
    $now = now();

    // Owner with an empty organisation (no events, no sales): the "empty org" edge case.
    $owner = $this->organizer('qa-owner@tica.test', 'qa_owner', 'QA Events', $hash, 0);
    // A second organiser with a very long name and ₦100,000,000 balance.
    $rich = $this->organizer('qa-rich@tica.test', 'qa_rich', 'The Extraordinarily Long Named Lagos Island Weekend Festival Of Music Food And Culture Organising Committee Limited', $hash, 100000000);

    foreach (['manager', 'finance'] as $role) {
      DB::table('organizer_team_members')->updateOrInsert(
        ['organizer_id' => $owner, 'email' => "qa-{$role}@tica.test"],
        ['name' => 'QA ' . ucfirst($role), 'role' => $role, 'password' => $hash, 'status' => 'active', 'accepted_at' => $now, 'created_at' => $now, 'updated_at' => $now]
      );
    }
    DB::table('scanner_staff')->updateOrInsert(
      ['email' => 'qa-gate@tica.test'],
      ['organizer_id' => $owner, 'name' => 'QA Gate', 'password' => $hash, 'role' => 'check_in', 'status' => 'active', 'auth_version' => 1, 'created_at' => $now, 'updated_at' => $now]
    );

    $admin = ['first_name' => 'QA', 'last_name' => 'Admin', 'email' => 'qa-admin@tica.test', 'password' => $hash, 'status' => 1, 'role_id' => null, 'updated_at' => $now];
    DB::table('admins')->updateOrInsert(['username' => 'qa_admin'], $admin + ['created_at' => $now]);

    DB::table('customers')->updateOrInsert(
      ['email' => 'qa-dashboard-buyer@tica.test'],
      ['fname' => 'QA', 'lname' => 'Buyer', 'username' => 'qa_dashboard_buyer', 'password' => $hash, 'status' => 1, 'email_verified_at' => $now, 'updated_at' => $now, 'created_at' => $now]
    );

    $this->seedPromotions();
    $this->seedIdentityCheck($rich, $now);

    $this->info('QA accounts ready.');
    return self::SUCCESS;
  }

  /**
   * A pending identity check for the second organiser: one document stored
   * and one whose file is gone, so the review page shows both states.
   */
  private function seedIdentityCheck(int $organizerId, $now): void
  {
    if (!Schema::hasTable('organizer_kyc_submissions') || !Schema::hasTable('organizer_kyc_documents')) {
      return;
    }
    DB::table('organizer_kyc_submissions')->updateOrInsert(['public_id' => 'qa-kyc-pending'], [
      'organizer_id' => $organizerId, 'entity_type' => 'individual', 'legal_name' => 'Ada QA Okafor',
      'id_type' => 'national_id', 'status' => 'pending', 'submitted_at' => $now, 'created_at' => $now, 'updated_at' => $now,
    ]);
    $submission = (int) DB::table('organizer_kyc_submissions')->where('public_id', 'qa-kyc-pending')->value('id');
    // A 1x1 PNG is enough for the preview to render.
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    $stored = 'kyc/qa/identity.png';
    \Illuminate\Support\Facades\Storage::disk('private')->put($stored, $png);
    foreach ([['identity', $stored, 'identity.png'], ['address', 'kyc/qa/address-lost.jpg', 'address.jpg']] as [$type, $path, $name]) {
      DB::table('organizer_kyc_documents')->updateOrInsert(['submission_id' => $submission, 'document_type' => $type], [
        'disk' => 'private', 'path' => $path, 'original_name' => $name, 'mime_type' => $type === 'identity' ? 'image/png' : 'image/jpeg',
        'size' => strlen($png), 'sha256' => hash('sha256', $png), 'created_at' => $now, 'updated_at' => $now,
      ]);
    }
  }

  private function organizer(string $email, string $username, string $name, string $hash, float $amount): int
  {
    $now = now();
    $values = ['username' => $username, 'password' => $hash, 'status' => '1', 'amount' => $amount, 'email_verified_at' => $now, 'updated_at' => $now];
    if (Schema::hasColumn('organizers', 'kyc_status')) {
      $values['kyc_status'] = 'verified';
    }
    if (Schema::hasColumn('organizers', 'verified_legal_name')) {
      $values['verified_legal_name'] = $name;
    }
    DB::table('organizers')->updateOrInsert(['email' => $email], $values + ['created_at' => $now]);
    $id = (int) DB::table('organizers')->where('email', $email)->value('id');
    $language = (int) DB::table('languages')->where('is_default', 1)->value('id');
    DB::table('organizer_infos')->updateOrInsert(['organizer_id' => $id], ['name' => $name, 'language_id' => $language ?: null, 'updated_at' => $now]);

    return $id;
  }

  /** One request waiting for review and one live placement, so the admin review page has something to show. */
  private function seedPromotions(): void
  {
    if (!Schema::hasTable('tica_promotion_campaigns') || !Schema::hasTable('tica_promotion_plans')) {
      return;
    }
    $plan = DB::table('tica_promotion_plans')->whereNull('archived_at')->orderBy('price')->first();
    $event = DB::table('events')->where('status', 1)->orderByDesc('id')->first();
    if (!$plan || !$event) {
      return;
    }
    $now = now();
    foreach ([
      ['TP-QAREVIEW01', 'pending_review', $now->copy()->addDays(3), $now->copy()->addDays(10)],
      ['TP-QALIVE0001', 'active', $now->copy()->subDays(2), $now->copy()->addDays(5)],
    ] as [$reference, $status, $starts, $ends]) {
      $values = collect([
        'organizer_id' => $event->organizer_id, 'event_id' => $event->id, 'plan_id' => $plan->id,
        'status' => $status, 'payment_status' => 'unpaid', 'placement' => $plan->placement ?? null,
        'price' => 0, 'currency' => $plan->currency ?? 'NGN', 'priority' => 100,
        'starts_at' => $starts, 'ends_at' => $ends, 'created_at' => $now, 'updated_at' => $now,
      ])->filter(fn ($value, $column) => Schema::hasColumn('tica_promotion_campaigns', $column))->all();
      DB::table('tica_promotion_campaigns')->updateOrInsert(['reference' => $reference], $values);
    }
  }
}
