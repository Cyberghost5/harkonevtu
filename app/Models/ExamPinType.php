<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ExamPinType extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'amount',
        'vtpass_service_id',
        'easyaccess_endpoint',
        'primebiller_provider_id',
        'payscribe_service_id',
        'instructions',
        'is_active',
    ];

    protected $casts = [
        'amount'    => 'decimal:2',
        'is_active' => 'boolean',
    ];

    // ─── Scopes ───────────────────────────────────────────────────────────────

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Resolve the configured API provider for this exam type,
     * falling back to the global epins_api setting when unselected.
     */
    public function resolveApi(): ?string
    {
        $specific = AppSetting::get('epins_api_' . $this->slug);
        if (!empty($specific)) {
            return $specific;
        }

        return AppSetting::get('epins_api') ?: null;
    }

    public function idForApi(string $api): ?string
    {
        return match ($api) {
            'payscribe'   => $this->payscribe_service_id ?: $this->slug,
            'vtpass'      => $this->vtpass_service_id ?: $this->slug,
            'easyaccess'  => $this->easyaccess_endpoint ?: $this->slug,
            'primebiller' => (string) ($this->primebiller_provider_id ?: $this->slug),
            default       => $this->slug,
        };
    }
}
