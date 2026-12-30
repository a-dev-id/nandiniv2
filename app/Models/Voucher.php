<?php

namespace App\Models;

use App\Services\Voucher\FixedPeriodValidity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class Voucher extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const TYPES = ['monetary', 'accommodation', 'dining', 'spa', 'experience', 'custom'];

    public const VALIDITY_STANDARD = 'days_after_issue';

    public const VALIDITY_FIXED_PERIOD = 'fixed_period';

    public const VALIDITY_TYPES = [self::VALIDITY_STANDARD, 'fixed_date', 'manual', self::VALIDITY_FIXED_PERIOD];

    public const DEACTIVATED_MANUALLY = 'manual';

    public const DEACTIVATED_EXPIRED = 'expired';

    public const AVAILABILITY_LABELS = [
        'active' => 'Active',
        'upcoming' => 'Upcoming',
        'expired' => 'Expired',
        'inactive' => 'Manually Inactive',
    ];

    protected $fillable = [
        'voucher_category_id',
        'experience_id',
        'title',
        'slug',
        'sku',
        'excerpt',
        'description',
        'inclusions',
        'terms_conditions',
        'image',
        'card_image',
        'gallery_images',
        'image_alt',
        'voucher_type',
        'face_value',
        'selling_price',
        'price_options',
        'discount_percentage',
        'currency',
        'price_type',
        'unit_type',
        'validity_type',
        'validity_days',
        'fixed_valid_from',
        'fixed_valid_until',
        'booking_start_date',
        'booking_expiry_date',
        'stay_start_date',
        'stay_end_date',
        'minimum_stay_nights',
        'minimum_quantity',
        'maximum_quantity',
        'purchase_limit_per_order',
        'allow_partial_redemption',
        'is_featured',
        'is_active',
        'sort_order',
        'meta_title',
        'meta_description',
    ];

    protected $casts = [
        'gallery_images' => 'array',
        'face_value' => 'integer',
        'selling_price' => 'integer',
        'price_options' => 'array',
        'discount_percentage' => 'integer',
        'validity_days' => 'integer',
        'fixed_valid_from' => 'date',
        'fixed_valid_until' => 'date',
        'booking_start_date' => 'date',
        'booking_expiry_date' => 'date',
        'stay_start_date' => 'date',
        'stay_end_date' => 'date',
        'minimum_stay_nights' => 'integer',
        'sales_close_date' => 'date',
        'auto_expired_at' => 'datetime',
        'minimum_quantity' => 'integer',
        'maximum_quantity' => 'integer',
        'purchase_limit_per_order' => 'integer',
        'allow_partial_redemption' => 'boolean',
        'is_featured' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (Voucher $voucher): void {
            $period = $voucher->fixedPeriod();
            $voucher->sales_close_date = $period?->salesCloseDate();

            if ($voucher->exists && ! $voucher->isDirty('is_active')) {
                return;
            }

            if ($voucher->is_active && $period?->isSalesClosed()) {
                throw ValidationException::withMessages([
                    'data.is_active' => 'This promotional period has expired. Correct the booking and stay dates before activating the voucher.',
                ]);
            }

            // The expiration cron writes with a query update, so anything arriving here is a person.
            if ($voucher->is_active !== null) {
                $voucher->auto_expired_at = null;
                $voucher->deactivation_reason = $voucher->is_active ? null : self::DEACTIVATED_MANUALLY;
            }
        });
    }

    public function isFixedPeriod(): bool
    {
        return $this->validity_type === self::VALIDITY_FIXED_PERIOD;
    }

    /** The current Fixed Period settings, or null for Standard Validity. */
    public function fixedPeriod(): ?FixedPeriodValidity
    {
        return FixedPeriodValidity::fromArray($this->only([
            'validity_type',
            'booking_start_date',
            'booking_expiry_date',
            'stay_start_date',
            'stay_end_date',
            'minimum_stay_nights',
        ]));
    }

    /**
     * The single answer to "may this product be bought right now?". It does not depend on
     * the expiration cron having run.
     */
    public function isAvailableForPurchase(): bool
    {
        if (! $this->is_active || $this->trashed() || $this->discounted_price <= 0) {
            return false;
        }

        // An incomplete Fixed Period is never sold.
        return ! $this->isFixedPeriod() || (bool) $this->fixedPeriod()?->isOnSale();
    }

    /** One of the AVAILABILITY_LABELS keys, for the admin panel. */
    public function availabilityStatus(): string
    {
        $period = $this->fixedPeriod();

        if (! $this->is_active && $this->deactivation_reason !== self::DEACTIVATED_EXPIRED) {
            return 'inactive';
        }

        if ($period?->isSalesClosed()) {
            return 'expired';
        }

        if (! $this->is_active || ($this->isFixedPeriod() && ! $period)) {
            return 'inactive';
        }

        return $period?->isUpcoming() ? 'upcoming' : 'active';
    }

    /** SQL counterpart of isAvailableForPurchase(), apart from the price check. */
    public function scopeAvailableForPurchase(Builder $query): Builder
    {
        $today = FixedPeriodValidity::today();

        return $query->where('is_active', true)->where(function (Builder $query) use ($today): void {
            $query->where('validity_type', '!=', self::VALIDITY_FIXED_PERIOD)
                ->orWhere(function (Builder $query) use ($today): void {
                    $query->whereDate('booking_start_date', '<=', $today)
                        ->whereDate('booking_expiry_date', '>', $today)
                        ->whereDate('sales_close_date', '>', $today);
                });
        });
    }

    public function scopeWithAvailabilityStatus(Builder $query, string $status): Builder
    {
        $today = FixedPeriodValidity::today();
        $closed = fn (Builder $query) => $query
            ->where('validity_type', self::VALIDITY_FIXED_PERIOD)
            ->whereNotNull('sales_close_date')
            ->whereDate('sales_close_date', '<=', $today);

        return match ($status) {
            'active' => $query->availableForPurchase(),
            'upcoming' => $query->where('is_active', true)
                ->where('validity_type', self::VALIDITY_FIXED_PERIOD)
                ->whereDate('booking_start_date', '>', $today)
                ->whereDate('sales_close_date', '>', $today),
            'expired' => $query->where($closed)->where(fn (Builder $query) => $query
                ->where('is_active', true)
                ->orWhere('deactivation_reason', self::DEACTIVATED_EXPIRED)),
            'inactive' => $query->where('is_active', false)->where(fn (Builder $query) => $query
                ->whereNull('deactivation_reason')
                ->orWhere('deactivation_reason', '!=', self::DEACTIVATED_EXPIRED)
                ->orWhereNot($closed)),
            default => $query,
        };
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(VoucherCategory::class, 'voucher_category_id');
    }

    public function experience(): BelongsTo
    {
        return $this->belongsTo(Experience::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('title');
    }

    public function scopeCheapestFirst(Builder $query): Builder
    {
        return $query
            ->orderByRaw('selling_price * (100 - COALESCE(discount_percentage, 0)) ASC')
            ->orderBy('sort_order')
            ->orderBy('title');
    }

    public function getPreviewImageAttribute(): ?string
    {
        return $this->card_image ?: $this->image;
    }

    public function getPurchasableAttribute(): bool
    {
        return $this->isAvailableForPurchase();
    }

    public function getHasDiscountAttribute(): bool
    {
        return $this->discount_percentage > 0;
    }

    public function getDiscountedPriceAttribute(): int
    {
        return $this->discountedPriceForOption();
    }

    public function availablePriceOptions(): array
    {
        return collect($this->price_options ?? [])
            ->map(fn (mixed $option, int|string $index): array => [
                'key' => (string) data_get($option, 'key', 'option-'.$index),
                'label' => trim((string) data_get($option, 'label')),
                'additional_price' => max(0, (int) data_get($option, 'additional_price', 0)),
            ])
            ->filter(fn (array $option): bool => $option['label'] !== '')
            ->values()
            ->all();
    }

    public function resolvePriceOption(?string $key = null): ?array
    {
        if (blank($key)) {
            return null;
        }

        $options = $this->availablePriceOptions();

        if ($options === []) {
            throw new InvalidArgumentException('The selected room option is not available.');
        }

        foreach ($options as $option) {
            if (hash_equals($option['key'], $key)) {
                return $option;
            }
        }

        throw new InvalidArgumentException('The selected room option is not available.');
    }

    public function originalPriceForOption(?array $option = null): int
    {
        return max(0, (int) $this->selling_price + (int) ($option['additional_price'] ?? 0));
    }

    public function discountedPriceForOption(?array $option = null): int
    {
        $percentage = min(100, max(0, (int) $this->discount_percentage));

        return (int) round($this->originalPriceForOption($option) * (100 - $percentage) / 100);
    }
}
