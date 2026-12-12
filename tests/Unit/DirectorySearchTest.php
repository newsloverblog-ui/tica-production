<?php

namespace Tests\Unit;

use App\Support\DirectorySearch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DirectorySearchPerson extends Model
{
  protected $connection = 'directory_search_test';
  protected $table = 'people';
  public $timestamps = false;
  protected $guarded = [];
}

class DirectorySearchTest extends TestCase
{
  protected function setUp(): void
  {
    parent::setUp();
    config(['database.connections.directory_search_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
    DB::purge('directory_search_test');
    Schema::connection('directory_search_test')->create('people', function ($table) {
      $table->id();
      $table->string('fname')->nullable();
      $table->string('lname')->nullable();
      $table->string('email')->nullable();
    });
    DirectorySearchPerson::insert([
      ['fname' => 'Dera', 'lname' => 'Osuji', 'email' => 'dera@example.com'],
      ['fname' => 'amaka', 'lname' => 'Bello', 'email' => 'amaka@example.com'],
      ['fname' => 'Chidi', 'lname' => 'Okafor', 'email' => 'chidi_100%@example.com'],
    ]);
  }

  private function names(string $search = '', ?string $sort = null): array
  {
    $query = DirectorySearchPerson::query();
    DirectorySearch::apply($query, $search, ['fname', 'lname', 'email']);
    DirectorySearch::sort($query, $sort, ['fname', 'lname']);

    return $query->pluck('fname')->all();
  }

  public function test_full_name_across_columns_matches_regardless_of_case(): void
  {
    $this->assertSame(['Dera'], $this->names('DERA osuji'));
    $this->assertSame(['amaka'], $this->names('AMAKA'));
  }

  public function test_percent_and_underscore_are_literal(): void
  {
    $this->assertSame(['Chidi'], $this->names('_100%'));
    $this->assertSame([], $this->names('%%'));
  }

  public function test_alphabetical_sorting_ignores_case(): void
  {
    $this->assertSame(['amaka', 'Chidi', 'Dera'], $this->names('', 'az'));
    $this->assertSame(['Dera', 'Chidi', 'amaka'], $this->names('', 'za'));
    $this->assertSame(['Chidi', 'amaka', 'Dera'], $this->names('', 'newest'));
  }
}
