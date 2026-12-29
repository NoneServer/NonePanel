<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Package extends Model
{
    public const LIMITS = ['disk_mb', 'inodes', 'cpu_percent', 'memory_mb', 'tasks', 'io_weight', 'fpm_children'];

    protected $fillable = ['name', 'name_en', 'description', 'description_en', 'disk_mb', 'inodes', 'cpu_percent', 'memory_mb', 'tasks', 'io_weight', 'fpm_children', 'php_versions', 'features', 'is_default', 'custom_for', 'for_sale', 'price_monthly', 'price_yearly'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'php_versions' => 'array', 'features' => 'array', 'for_sale' => 'boolean', 'price_monthly' => 'integer', 'price_yearly' => 'integer'];
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    /** Paylaşılan paketler: hesaba özel sınırlar (custom_for) seçim listelerinde görünmez */
    public function scopeShared($q)
    {
        return $q->whereNull('custom_for');
    }

    public function isCustom(): bool
    {
        return filled($this->custom_for);
    }

    /** Geçerli dildeki ad (İngilizcesi boşsa Türkçesi) */
    public function label(): string
    {
        if ($this->isCustom()) {
            return __('Özel sınırlar (:u)', ['u' => $this->custom_for]);
        }

        return app()->getLocale() === 'en' && filled($this->name_en) ? $this->name_en : (string) $this->name;
    }

    /** Geçerli dildeki açıklama (İngilizcesi boşsa Türkçesi) */
    public function blurb(): ?string
    {
        if ($this->isCustom()) {
            return __('Yalnızca :u hesabı kullanır', ['u' => $this->custom_for]);
        }
        return app()->getLocale() === 'en' && filled($this->description_en) ? $this->description_en : $this->description;
    }

    /** Pakette seçilebilecek PHP sürümleri: kurulu sürümlerden pakete izin verilenler */
    public function allowedPhp(array $installed): array
    {
        return $this->php_versions ? array_values(array_intersect($installed, $this->php_versions)) : $installed;
    }

    /** NoneCore account.create "limits" parametresi */
    public function limits(): array
    {
        return array_map('intval', $this->only(self::LIMITS));
    }
}
