<?php

namespace App\Services\Voucher;

use App\Models\IssuedVoucher;
use App\Models\Voucher;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * The booking and stay periods of a "Fixed Period" voucher.
 *
 * Every date is a plain Y-m-d calendar date in Bali time, whatever timezone the server
 * or the application is set to. The booking expiry date is an exclusive cutoff: sales
 * stop at 00:00 Bali time on that date.
 */
final class FixedPeriodValidity
{
    public const TIMEZONE = 'Asia/Makassar';

    private const DISPLAY_FORMAT = 'j F Y';

    public function __construct(
        public readonly string $bookingStart,
        public readonly string $bookingExpiry,
        public readonly string $stayStart,
        public readonly string $stayEnd,
        public readonly int $minimumNights,
    ) {}

    /** The current calendar date in Bali. */
    public static function today(): string
    {
        return CarbonImmutable::now(self::TIMEZONE)->toDateString();
    }

    /**
     * Reads the settings of a voucher product or a stored snapshot. Returns null when the
     * data is not a Fixed Period or is incomplete.
     */
    public static function fromArray(?array $data): ?self
    {
        if (($data['validity_type'] ?? null) !== Voucher::VALIDITY_FIXED_PERIOD) {
            return null;
        }

        $dates = [];

        foreach (['booking_start_date', 'booking_expiry_date', 'stay_start_date', 'stay_end_date'] as $field) {
            $dates[] = self::date($data[$field] ?? null);
        }

        $nights = (int) ($data['minimum_stay_nights'] ?? 0);

        if (in_array(null, $dates, true) || $nights < 1) {
            return null;
        }

        return new self(...[...$dates, $nights]);
    }

    /** The validity that was snapshotted when this voucher was bought. */
    public static function fromIssued(IssuedVoucher $voucher): ?self
    {
        return self::fromArray(data_get($voucher->metadata, 'validity'));
    }

    public function toArray(): array
    {
        return [
            'validity_type' => Voucher::VALIDITY_FIXED_PERIOD,
            'booking_start_date' => $this->bookingStart,
            'booking_expiry_date' => $this->bookingExpiry,
            'stay_start_date' => $this->stayStart,
            'stay_end_date' => $this->stayEnd,
            'minimum_stay_nights' => $this->minimumNights,
        ];
    }

    /**
     * First date on which the voucher can no longer be bought: the booking expiry date, or
     * earlier when the remaining stay period cannot hold the minimum number of nights.
     */
    public function salesCloseDate(): string
    {
        $stayCutoff = CarbonImmutable::parse($this->stayEnd)
            ->subDays($this->minimumNights)
            ->addDay()
            ->toDateString();

        return min($this->bookingExpiry, $stayCutoff);
    }

    public function lastPurchaseDate(): string
    {
        return CarbonImmutable::parse($this->salesCloseDate())->subDay()->toDateString();
    }

    public function isUpcoming(): bool
    {
        return self::today() < $this->bookingStart;
    }

    public function isSalesClosed(): bool
    {
        return self::today() >= $this->salesCloseDate();
    }

    public function isOnSale(): bool
    {
        return ! $this->isUpcoming() && ! $this->isSalesClosed();
    }

    /** Why these stay dates cannot be used with this voucher, or null when they can. */
    public function stayError(mixed $checkIn, mixed $checkOut): ?string
    {
        $checkIn = self::date($checkIn);
        $checkOut = self::date($checkOut);

        if ($checkIn === null || $checkOut === null) {
            return 'Check-in and check-out dates are required for this voucher.';
        }

        if ($checkIn < $this->stayStart) {
            return 'Check-in must be on or after '.self::format($this->stayStart).'.';
        }

        if ($checkOut > $this->stayEnd) {
            return 'Check-out must be on or before '.self::format($this->stayEnd).'.';
        }

        $nights = (int) CarbonImmutable::parse($checkIn)->diffInDays(CarbonImmutable::parse($checkOut), false);

        if ($nights < $this->minimumNights) {
            return 'This voucher requires a minimum stay of '.$this->nightsLabel().'.';
        }

        return null;
    }

    public function bookingPeriodLabel(): string
    {
        // A window that never opens would otherwise print as "end before start".
        return self::format($this->bookingStart).' – '.self::format(max($this->bookingStart, $this->lastPurchaseDate()));
    }

    public function stayPeriodLabel(): string
    {
        return self::format($this->stayStart).' – '.self::format($this->stayEnd);
    }

    public function nightsLabel(): string
    {
        return $this->minimumNights.' '.($this->minimumNights === 1 ? 'night' : 'nights');
    }

    /** @return array<string, string> Customer-facing label => value. */
    public function rows(): array
    {
        return [
            'Booking Period' => $this->bookingPeriodLabel(),
            'Stay Period' => $this->stayPeriodLabel(),
            'Minimum Stay' => $this->nightsLabel(),
        ];
    }

    public static function format(string $date): string
    {
        return CarbonImmutable::parse($date)->format(self::DISPLAY_FORMAT);
    }

    private static function date(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value)->toDateString() : null;
    }
}
