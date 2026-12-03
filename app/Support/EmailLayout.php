<?php

namespace App\Support;

final class EmailLayout
{
    private const DETAIL_FIELDS = [
        'Order reference' => 'order_id', 'Amount' => 'amount', 'Withdrawal amount' => 'withdraw_amount',
        'Reference' => 'reference', 'Current balance' => 'current_balance', 'Fees' => 'charge',
        'Amount payable' => 'payable_amount', 'Withdrawal method' => 'withdraw_method', 'Transaction ID' => 'transaction_id',
    ];

    public static function actionStyle(string $color, int $weight): string
    {
        return "display:inline-block;box-sizing:border-box;width:100%;padding:15px 16px;border:1px solid {$color};border-radius:7px;background-color:{$color};color:#FFFFFF;font-size:14px;font-weight:{$weight};line-height:1.4;text-align:center;text-decoration:none";
    }

    public static function render(string $subject, string $body, ?string $type = null, array $data = []): string
    {
        // Full messages, including queued emails rendered earlier, already have a layout.
        if (trim(strip_tags($body)) === '' || preg_match('/^\s*(?:<!doctype\s+html\b|<html\b)/i', $body)) {
            return $body;
        }

        $frame = EmailDesign::frame($type, $data);
        [$intro, $after, $details, $action] = self::sections($body, $frame, $type);
        if (!$action && !empty($data['action_url']) && !empty($data['action_label'])) {
            $action = ['url' => $data['action_url'], 'label' => $data['action_label']];
        }
        if ($frame && $frame['detailsTitle'] && !$details) {
            foreach (self::DETAIL_FIELDS as $label => $key) {
                if (isset($data[$key]) && is_scalar($data[$key]) && (string) $data[$key] !== '') {
                    $details[$label] = (string) $data[$key];
                }
            }
        }

        return view('emails.transactional', compact('subject', 'frame', 'intro', 'after', 'details', 'action'))->render();
    }

    private static function sections(string $body, ?array $frame, ?string $type): array
    {
        // Keep arbitrary editor markup as a single block. Catalog paragraphs can be arranged into the design's sections.
        preg_match_all('~<p\b[^>]*>.*?</p>~is', trim($body), $matches);
        if (!$frame || !preg_match('~^(?:\s*<p\b[^>]*>(?:(?!</?p\b).)*</p>)+\s*$~is', $body)) {
            return [$body, '', [], null];
        }

        $copy = $details = [];
        $action = null;
        foreach ($matches[0] as $paragraph) {
            $plain = self::plain($paragraph);
            if ($plain === '') {
                continue;
            }
            if (!$action && preg_match('~<a\b[^>]*\bhref=([\x22\x27])(https?://[^\x22\x27<>]+)\1[^>]*>(.*?)</a>~is', $paragraph, $match)) {
                $label = self::plain($match[3]);
                if ($label !== '' && ($label === $plain || in_array($type, ['verify_email', 'reset_password'], true))) {
                    $action = ['url' => self::plain($match[2]), 'label' => $label];
                    continue;
                }
            }
            $rows = self::detailRows($paragraph);
            if ($rows && $frame['detailsTitle'] && !array_intersect_key($details, $rows)) {
                $details += $rows;
                continue;
            }
            if ($plain !== trim((string) $frame['note']) || $plain === '') {
                $copy[] = $paragraph;
            }
        }

        return [implode('', array_slice($copy, 0, 2)), implode('', array_slice($copy, 2)), $details, $action];
    }

    private static function detailRows(string $paragraph): array
    {
        $rows = [];
        if (preg_match('~<(?:a|img|table)\b~i', $paragraph)) {
            return [];
        }
        foreach (preg_split('~<br\s*/?>~i', $paragraph) as $part) {
            $line = self::plain($part);
            if (!preg_match('/^(Amount|Reference|Refund reference|Order reference|Order|Booking Id|Reason|Bank|Account|Changed at|Tickets|Ticket|Tickets sold|Gross sales|Gross amount|Date|Venue|Update|Refund information|Name|Email|Subject|Organisation|Phone|Provider|Event)\s*:\s*(.*)$/is', $line, $match)) {
                return [];
            }
            if ($match[2] !== '') {
                $rows[$match[1]] = $match[2];
            }
        }

        return $rows;
    }

    private static function plain(string $html): string
    {
        return trim(str_replace("\u{00A0}", ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
