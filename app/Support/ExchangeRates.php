<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Dated exchange rates for showing CAD figures in USD / EUR / GBP.
 *
 * Source: the Central Bank of Azerbaijan's official daily rates (cbar.az XML, no key). CBAR quotes every currency in
 * AZN, so 1 CAD in USD = (CAD→AZN) / (USD→AZN). If cbar.az cannot be reached, the same CBAR figures are read from
 * valyuta.com's calculator (X/AZN pairs only: its cross pairs come from another source). Rates are fetched at most
 * once a day, the first time someone needs them; a failed fetch is retried after an hour. Staff can enter a rate by
 * hand: for the same day a manual rate wins.
 */
class ExchangeRates
{
    public const CURRENCIES = ['USD', 'EUR', 'GBP'];
    public const STALE_DAYS = 2;
    private const TZ = 'Asia/Baku'; // CBAR's business day

    /** @return array<string, array{rate: float, date: string, source: string, by: ?string, stale: bool}> 1 CAD = rate */
    public static function latest(bool $refresh = true): array
    {
        if ($refresh) {
            self::refreshIfDue();
        }
        $out = [];
        foreach (self::CURRENCIES as $code) {
            $row = DB::table('exchange_rates')->leftJoin('users', 'users.id', '=', 'exchange_rates.created_by')
                ->where('currency', $code)
                ->orderByDesc('rate_date')->orderByRaw("source = 'manual' desc")->orderByDesc('exchange_rates.id')
                ->first(['rate_date', 'per_cad', 'source', 'users.name as by']);
            if ($row && (float) $row->per_cad > 0) {
                $date = Carbon::parse($row->rate_date)->toDateString();
                $out[$code] = ['rate' => round((float) $row->per_cad, 6), 'date' => $date, 'source' => $row->source, 'by' => $row->by,
                    'stale' => Carbon::parse($date, self::TZ)->diffInDays(now(self::TZ)->startOfDay()) > self::STALE_DAYS];
            }
        }

        return $out;
    }

    /** Fetches today's rates unless they are stored already or a fetch was tried in the last hour. */
    public static function refreshIfDue(): void
    {
        if (!config('services.exchange_rates.auto', true)) {
            return;
        }
        $today = now(self::TZ)->toDateString();
        if (DB::table('exchange_rates')->where('rate_date', $today)->whereIn('source', ['cbar', 'valyuta'])->count() >= count(self::CURRENCIES)) {
            return;
        }
        if (!Cache::add('exchange-rates:tried:'.$today, true, now()->addHour())) {
            return;
        }
        self::fetch($today);
    }

    /** Stores the day's rates; returns the source used, or null if neither source answered. */
    public static function fetch(string $date): ?string
    {
        $codes = array_merge(['CAD'], self::CURRENCIES);
        foreach (['cbar' => fn () => self::fromCbar($date, $codes), 'valyuta' => fn () => self::fromValyuta($date, $codes)] as $source => $read) {
            try {
                $azn = $read();
            } catch (\Throwable $e) {
                Log::warning('Exchange rates: '.$source.' failed: '.$e->getMessage());
                continue;
            }
            if (count($azn) === count($codes)) {
                foreach (self::CURRENCIES as $code) {
                    DB::table('exchange_rates')->updateOrInsert(['rate_date' => $date, 'currency' => $code, 'source' => $source],
                        ['per_cad' => round($azn['CAD'] / $azn[$code], 8), 'updated_at' => now(), 'created_at' => now()]);
                }

                return $source;
            }
        }

        return null;
    }

    /** @return array<string, float> AZN for one unit of each currency (CBAR XML, e.g. cbar.az/currencies/22.12.2026.xml) */
    private static function fromCbar(string $date, array $codes): array
    {
        $res = Http::timeout(6)->accept('application/xml')->get('https://www.cbar.az/currencies/'.Carbon::parse($date)->format('d.m.Y').'.xml');
        if (!$res->ok()) {
            return [];
        }
        $xml = @simplexml_load_string($res->body());
        $out = [];
        foreach ($xml ? $xml->xpath('//Valute') : [] as $v) {
            $code = (string) $v['Code'];
            $nominal = (float) str_replace(',', '.', (string) $v->Nominal) ?: 1.0;
            $value = (float) str_replace(',', '.', (string) $v->Value);
            if (in_array($code, $codes, true) && $value > 0) {
                $out[$code] = $value / $nominal;
            }
        }

        return $out;
    }

    /** @return array<string, float> the same CBAR figures from valyuta.com (X/AZN pairs, source "cbar" only) */
    private static function fromValyuta(string $date, array $codes): array
    {
        $out = [];
        foreach ($codes as $code) {
            $res = Http::timeout(6)->acceptJson()->get('https://www.valyuta.com/api/calculator/'.$code.'/AZN/'.$date);
            $row = $res->ok() ? ($res->json('body.0') ?? null) : null;
            if (is_array($row) && ($row['source'] ?? '') === 'cbar' && (float) ($row['result'] ?? 0) > 0) {
                $out[$code] = (float) $row['result'];
            }
        }

        return $out;
    }

    /** Staff-entered rates (1 CAD = rate), dated today. An empty rate removes nothing: older rates stay as history. */
    public static function saveManual(array $input, ?int $userId): void
    {
        $today = now(self::TZ)->toDateString();
        foreach (self::CURRENCIES as $code) {
            $rate = (float) ($input[$code] ?? 0);
            if ($rate > 0) {
                $current = self::latest(false)[$code] ?? null;
                if ($current && abs($current['rate'] - round($rate, 6)) < 0.0000005) {
                    continue; // unchanged: keep the source and date it came with
                }
                DB::table('exchange_rates')->updateOrInsert(['rate_date' => $today, 'currency' => $code, 'source' => 'manual'],
                    ['per_cad' => round($rate, 8), 'created_by' => $userId, 'updated_at' => now(), 'created_at' => now()]);
            }
        }
    }
}
