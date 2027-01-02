<?php

/**
 * Formal gold-handover, affinity discount, waiver, and session settlement ledger for
 * adult worker NPCs (v0.8.0).
 *
 * Uses CHIM 4 PhysicalFact items_transferred receipts (gold FormID 0000000F) with
 * duplicate-receipt protection across game.event.received and game.event.recorded.
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\PluginContext;
use Throwable;

final class WorkerLedger
{
    public const STORE_KEY = 'worker_ledger';
    public const GOLD_FORM_ID = '0000000F';
    private const DEDUPE_GAMETS_WINDOW = 20;
    private const DEDUPE_UNIX_WINDOW = 10;

    /** @var array<string, array<string, mixed>> */
    private array $memory = [];

    public function __construct(private readonly ?RequestCache $cache = null)
    {
    }

    /**
     * Computes effective gold price after optional affinity discounts.
     *
     * @param array<string, mixed> $profile
     * @param array<string, int>|null $vector
     * @param array<string, bool|int> $tuning
     */
    public static function effectivePrice(array $profile, ?array $vector, bool $affinityDiscounts = true, array $tuning = []): int
    {
        $base = max(0, (int) ($profile['worker_price_gold'] ?? 150));
        if ($base === 0 || !$affinityDiscounts || $vector === null) {
            return $base;
        }
        $love = (int) ($vector['Love'] ?? 0);
        $affection = (int) ($vector['Affection'] ?? 0);

        $t3Warmth = (int) ($tuning['worker_discount_tier3_warmth'] ?? 80);
        $t3Pct = max(0, min(95, (int) ($tuning['worker_discount_tier3_pct'] ?? 50)));
        $t2Aff = (int) ($tuning['worker_discount_tier2_affection'] ?? 60);
        $t2Pct = max(0, min(95, (int) ($tuning['worker_discount_tier2_pct'] ?? 20)));
        $t1Aff = (int) ($tuning['worker_discount_tier1_affection'] ?? 40);
        $t1Pct = max(0, min(95, (int) ($tuning['worker_discount_tier1_pct'] ?? 10)));

        $applyPct = static function (int $amount, int $pct): int {
            if ($pct <= 0) {
                return $amount;
            }
            if ($pct === 50) {
                return intdiv($amount, 2);
            }
            return max(0, (int) round($amount * ((100 - $pct) / 100)));
        };

        if (max($love, $affection) >= $t3Warmth) {
            return $applyPct($base, $t3Pct);
        }
        if ($affection >= $t2Aff) {
            return $applyPct($base, $t2Pct);
        }
        if ($affection >= $t1Aff) {
            return $applyPct($base, $t1Pct);
        }
        return $base;
    }

    /**
     * Returns true when a transferred item entry represents Skyrim gold / septims.
     */
    public static function isGoldItem(?string $name, ?string $formId): bool
    {
        if ($formId !== null && trim($formId) !== '') {
            $cleanHex = strtoupper(ltrim(preg_replace('/^0x/i', '', trim($formId)) ?? '', '0'));
            if ($cleanHex === 'F') {
                return true;
            }
        }
        $low = strtolower(trim((string) ($name ?? '')));
        return in_array($low, ['gold', 'septim', 'septims', 'gold coin', 'gold coins'], true);
    }

    /**
     * Reads current payment/waiver state for a worker NPC, expiring stale windows.
     *
     * @param array<string, mixed> $profile
     * @param array<string, int>|null $vector
     * @param array<string, bool|int> $tuning
     * @return array<string, mixed>
     */
    public function getState(
        PluginContext $context,
        ?int $characterId,
        ?string $name,
        array $profile,
        ?array $vector,
        bool $affinityDiscounts = true,
        int $paidWindowSec = 900,
        int $nowUnix = 0,
        array $tuning = [],
    ): array {
        $now = $nowUnix > 0 ? $nowUnix : time();
        $window = max(60, $paidWindowSec);
        $effective = self::effectivePrice($profile, $vector, $affinityDiscounts, $tuning);
        $basePrice = max(0, (int) ($profile['worker_price_gold'] ?? 150));

        $all = $this->readAll($context);
        $key = self::findKey($all, $characterId, $name);
        $rec = ($key !== null && is_array($all[$key] ?? null))
            ? $all[$key]
            : self::blank($characterId ?? 0, trim((string) ($name ?? '')));

        $status = (string) ($rec['status'] ?? 'unpaid');
        $paidGold = max(0, (int) ($rec['paid_gold'] ?? 0));
        $paidAt = (int) ($rec['paid_at'] ?? 0);
        $waivedUntil = (int) ($rec['waived_until'] ?? 0);

        if ($status === 'waived' && $waivedUntil > 0 && $now > $waivedUntil) {
            $status = 'unpaid';
            $waivedUntil = 0;
        }
        if (in_array($status, ['paid', 'partial'], true) && $paidAt > 0 && ($now - $paidAt) > $window) {
            $status = 'unpaid';
            $paidGold = 0;
            $paidAt = 0;
        }
        if ($status === 'partial' && $paidGold >= $effective && $effective > 0) {
            $status = 'paid';
        }

        $remaining = max(0, $effective - $paidGold);
        $canProceed = ($effective === 0 || $status === 'paid' || $status === 'waived');

        return [
            'character_id' => (int) ($rec['character_id'] ?? ($characterId ?? 0)),
            'name' => (string) ($rec['name'] ?? trim((string) ($name ?? ''))),
            'status' => $status,
            'paid_gold' => $paidGold,
            'base_price' => $basePrice,
            'effective_price' => $effective,
            'remaining_gold' => $canProceed ? 0 : $remaining,
            'can_proceed' => $canProceed,
            'discount_applied' => $basePrice > $effective,
            'paid_at' => $paidAt,
            'waived_until' => $waivedUntil,
            'completed_sessions' => (int) ($rec['completed_sessions'] ?? 0),
            'total_earned_gold' => (int) ($rec['total_earned_gold'] ?? 0),
            'updated_at' => (int) ($rec['updated_at'] ?? 0),
        ];
    }

    /**
     * Credits a gold handover toward a worker's effective fee, deduplicating repeated
     * deliveries across game.event.received and game.event.recorded.
     *
     * @param array<string, mixed> $profile
     * @param array<string, int>|null $vector
     * @param array<string, bool|int> $tuning
     * @return array<string, mixed>
     */
    public function recordGoldReceived(
        PluginContext $context,
        int $characterId,
        string $name,
        int $goldCount,
        array $profile,
        ?array $vector,
        bool $affinityDiscounts = true,
        int $paidWindowSec = 900,
        int $gamets = 0,
        int $nowUnix = 0,
        array $tuning = [],
    ): array {
        $name = trim($name);
        if ($goldCount <= 0 || ($characterId <= 0 && $name === '')) {
            return $this->getState($context, $characterId, $name, $profile, $vector, $affinityDiscounts, $paidWindowSec, $nowUnix, $tuning);
        }
        $now = $nowUnix > 0 ? $nowUnix : time();
        $window = max(60, $paidWindowSec);
        $effective = self::effectivePrice($profile, $vector, $affinityDiscounts, $tuning);

        $all = $this->readAll($context);
        $key = self::findOrCreateKey($all, $characterId, $name);
        $rec = is_array($all[$key] ?? null) ? $all[$key] : self::blank($characterId, $name);

        // Deduplicate identical gold receipts fired by both received + recorded hooks.
        $lastG = (int) ($rec['last_receipt_gamets'] ?? 0);
        $lastU = (int) ($rec['last_receipt_unix'] ?? 0);
        $lastAmt = (int) ($rec['last_receipt_amount'] ?? 0);
        if ($lastAmt === $goldCount) {
            if ($gamets > 0 && $lastG > 0 && abs($gamets - $lastG) <= self::DEDUPE_GAMETS_WINDOW) {
                return $this->getState($context, $characterId, $name, $profile, $vector, $affinityDiscounts, $paidWindowSec, $now, $tuning);
            }
            if ($gamets === 0 && $lastU > 0 && abs($now - $lastU) <= self::DEDUPE_UNIX_WINDOW) {
                return $this->getState($context, $characterId, $name, $profile, $vector, $affinityDiscounts, $paidWindowSec, $now, $tuning);
            }
        }

        // Expire stale previous partial credit before accumulating.
        $prevPaidAt = (int) ($rec['paid_at'] ?? 0);
        $prevPaid = ((string) ($rec['status'] ?? 'unpaid') === 'partial' && $prevPaidAt > 0 && ($now - $prevPaidAt) <= $window)
            ? (int) ($rec['paid_gold'] ?? 0)
            : 0;

        $newPaid = $prevPaid + $goldCount;
        $isPaid = ($effective === 0 || $newPaid >= $effective);

        if ($characterId > 0) {
            $rec['character_id'] = $characterId;
        }
        if ($name !== '') {
            $rec['name'] = $name;
        }
        $rec['status'] = $isPaid ? 'paid' : 'partial';
        $rec['paid_gold'] = $newPaid;
        $rec['effective_price'] = $effective;
        $rec['paid_at'] = $now;
        $rec['waived_until'] = 0;
        $rec['last_receipt_gamets'] = $gamets;
        $rec['last_receipt_unix'] = $now;
        $rec['last_receipt_amount'] = $goldCount;
        $rec['updated_at'] = $now;

        $all[$key] = $rec;
        $this->writeAll($context, $all);

        return $this->getState($context, $characterId, $name, $profile, $vector, $affinityDiscounts, $paidWindowSec, $now, $tuning);
    }

    /**
     * Grants a temporary one-session waiver (GiveFreeService).
     *
     * @return array<string, mixed>
     */
    public function grantWaiver(
        PluginContext $context,
        int $characterId,
        string $name,
        int $windowSec = 900,
        int $nowUnix = 0,
    ): array {
        $name = trim($name);
        if ($characterId <= 0 && $name === '') {
            return self::blank(0, '');
        }
        $now = $nowUnix > 0 ? $nowUnix : time();
        $all = $this->readAll($context);
        $key = self::findOrCreateKey($all, $characterId, $name);
        $rec = is_array($all[$key] ?? null) ? $all[$key] : self::blank($characterId, $name);

        if ($characterId > 0) {
            $rec['character_id'] = $characterId;
        }
        if ($name !== '') {
            $rec['name'] = $name;
        }
        $rec['status'] = 'waived';
        $rec['waived_until'] = $now + max(60, $windowSec);
        $rec['updated_at'] = $now;

        $all[$key] = $rec;
        $this->writeAll($context, $all);
        return $rec;
    }

    /**
     * Settles a paid or waived session when the scene ends: increments completed sessions,
     * credits total_earned_gold, and resets current status back to unpaid for next time.
     *
     * @return array<string, mixed>|null
     */
    public function settleSession(
        PluginContext $context,
        ?int $characterId,
        ?string $name,
        int $nowUnix = 0,
    ): ?array {
        $all = $this->readAll($context);
        $key = self::findKey($all, $characterId, $name);
        if ($key === null || !is_array($all[$key] ?? null)) {
            return null;
        }
        $rec = $all[$key];
        $status = (string) ($rec['status'] ?? 'unpaid');
        if ($status !== 'paid' && $status !== 'waived') {
            return null;
        }
        $now = $nowUnix > 0 ? $nowUnix : time();
        $rec['completed_sessions'] = (int) ($rec['completed_sessions'] ?? 0) + 1;
        if ($status === 'paid') {
            $rec['total_earned_gold'] = (int) ($rec['total_earned_gold'] ?? 0) + max(0, (int) ($rec['paid_gold'] ?? 0));
        }
        $rec['status'] = 'unpaid';
        $rec['paid_gold'] = 0;
        $rec['paid_at'] = 0;
        $rec['waived_until'] = 0;
        $rec['updated_at'] = $now;

        $all[$key] = $rec;
        $this->writeAll($context, $all);
        return $rec;
    }

    public function resetActor(PluginContext $context, ?int $characterId, ?string $name): void
    {
        $all = $this->readAll($context);
        $key = self::findKey($all, $characterId, $name);
        if ($key === null) {
            return;
        }
        $rec = $all[$key];
        $rec['status'] = 'unpaid';
        $rec['paid_gold'] = 0;
        $rec['paid_at'] = 0;
        $rec['waived_until'] = 0;
        $rec['last_receipt_gamets'] = 0;
        $rec['last_receipt_unix'] = 0;
        $rec['last_receipt_amount'] = 0;
        $rec['updated_at'] = time();
        $all[$key] = $rec;
        $this->writeAll($context, $all);
    }

    public function clearAll(PluginContext $context): void
    {
        $this->memory = [];
        try {
            if ($this->cache !== null) {
                $this->cache->saveSet($context, self::STORE_KEY, []);
            } else {
                $context->saveStore()->set(self::STORE_KEY, []);
            }
        } catch (Throwable) {
            // No active save yet.
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function blank(int $characterId, string $name): array
    {
        return [
            'character_id' => $characterId,
            'name' => $name,
            'status' => 'unpaid',
            'paid_gold' => 0,
            'effective_price' => 0,
            'paid_at' => 0,
            'waived_until' => 0,
            'completed_sessions' => 0,
            'total_earned_gold' => 0,
            'last_receipt_gamets' => 0,
            'last_receipt_unix' => 0,
            'last_receipt_amount' => 0,
            'updated_at' => 0,
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $all
     */
    private static function findKey(array $all, ?int $characterId, ?string $name): ?string
    {
        $needle = $name !== null ? strtolower(trim($name)) : '';
        if ($needle !== '' && isset($all[$needle])) {
            return $needle;
        }
        if ($characterId !== null && $characterId > 0) {
            foreach ($all as $k => $rec) {
                if (is_array($rec) && (int) ($rec['character_id'] ?? 0) === $characterId) {
                    return (string) $k;
                }
            }
            $idKey = 'id_' . $characterId;
            if (isset($all[$idKey])) {
                return $idKey;
            }
        }
        return null;
    }

    /**
     * @param array<string, array<string, mixed>> $all
     */
    private static function findOrCreateKey(array $all, int $characterId, string $name): string
    {
        $existing = self::findKey($all, $characterId, $name);
        if ($existing !== null) {
            return $existing;
        }
        $needle = strtolower(trim($name));
        return $needle !== '' ? $needle : 'id_' . $characterId;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function readAll(PluginContext $context): array
    {
        try {
            $stored = $this->cache !== null
                ? $this->cache->saveGet($context, self::STORE_KEY)
                : $context->saveStore()->get(self::STORE_KEY);
            if (is_array($stored)) {
                $this->memory = $stored;
                return $stored;
            }
        } catch (Throwable) {
            // In-memory fallback.
        }
        return $this->memory;
    }

    /**
     * @param array<string, array<string, mixed>> $all
     */
    private function writeAll(PluginContext $context, array $all): void
    {
        $this->memory = $all;
        try {
            if ($this->cache !== null) {
                $this->cache->saveSet($context, self::STORE_KEY, $all);
            } else {
                $context->saveStore()->set(self::STORE_KEY, $all);
            }
        } catch (Throwable) {
            // Ignore when no active save is loaded.
        }
    }
}
