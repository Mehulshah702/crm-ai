<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Per-admin fallback text for {{product_name:id}} style tags whose product no
 * longer exists — see \App\Traits\FollowupAutomation::resolveFollowupVariables().
 */
class ProductVariableDefault extends Model
{
    use HasFactory;

    /**
     * Used until an admin sets their own. A dash reads as "nothing here" in a
     * sentence, which beats both a raw tag and a silent gap.
     */
    public const MISSING = '-';

    public const SEED = [
        'default_name'  => self::MISSING,
        'default_price' => self::MISSING,
        'default_sku'   => self::MISSING,
    ];

    protected $fillable = [
        'admin_id',
        'default_name',
        'default_price',
        'default_sku',
    ];

    /** Resolved once per request — a followup batch resolves many tags. */
    private static array $cache = [];

    public static function forAdmin(?int $adminId): self
    {
        if ($adminId === null) {
            return new self(self::SEED);
        }

        return self::$cache[$adminId] ??= self::firstWhere('admin_id', $adminId)
            ?? new self(self::SEED);
    }

    /** Forget the cached row after a save, so the next read sees the new values. */
    public static function forget(?int $adminId): void
    {
        unset(self::$cache[$adminId]);
    }

    /**
     * Fallback for one field, e.g. 'product_name' → default_name.
     * Falls through to the seed when the admin left the field empty.
     */
    public function forTag(string $tag): string
    {
        $column = 'default_' . str_replace('product_', '', $tag);

        if (! array_key_exists($column, self::SEED)) {
            return '';
        }

        $value = $this->{$column};

        return $value !== null && $value !== '' ? (string) $value : self::SEED[$column];
    }
}
