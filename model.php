<?php

namespace App\Models;

use App\Enums\Users\WorkShift;
use App\Events\ClearEvolutionCacheEvent;
use App\Observers\ResidentEvolutionObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Str;

/**
 * @property string $id
 * @property float $evaluation_score
 * @property string $work_shift
 * @property int $medication_level
 * @property int $hygiene_level
 * @property int $tiding_level
 * @property int $participation_level
 * @property int $engagement_score
 * @property int $feeding_level
 * @property int $humor_level
 * @property int $social_interaction_level
 * @property int $sleep_quality_level
 * @property int $physical_activity_level
 * @property string $resident_id
 * @property string $user_id
 * @property string $tenant_id
 * @property string $created_at
 * @property string $change_justification
 * @property string $hash_key
 *
 * @mixin Builder
 */
#[ObservedBy(ResidentEvolutionObserver::class)]
class ResidentEvolution extends Model
{
    use SoftDeletes;

    /**
     * @var string
     */
    protected $table = 'resident_evolutions';

    /**
     * @var string[]
     */
    protected $fillable = [
        'user_id',
        'evaluation_score',
        'work_shift',
        'medication_level',
        'hygiene_level',
        'tiding_level',
        'participation_level',
        'engagement_score',
        'feeding_level',
        'humor_level',
        'social_interaction_level',
        'sleep_quality_level',
        'physical_activity_level',
        'user_id',
        'resident_id',
        'created_at',
        'change_justification',
        'hash_key',
    ];

    protected $casts = [
        'social_interaction'   => 'array',
        'change_justification' => 'array',
        'evaluation_score'     => 'float',
        'work_shift'           => WorkShift::class,
    ];

    protected $guarded = ['hash_key'];

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->hash_key)) {
                $model->hash_key = Str::uuid();
            }
            $model->user_id = auth()->user()->id;
            $model->tenant_id = auth()->user()->getTenantId();
        });

        static::updating(function ($model) {
            $model->user_id = $model->user_id ?? auth()->user()->id;
            $model->tenant_id = $model->tenant_id ?? auth()->user()->getTenantId();
        });
    }

    protected static function booted(): void
    {
        static::created(function ($evolution) {
            event(new ClearEvolutionCacheEvent($evolution));
        });

        static::updated(function ($evolution) {
            event(new ClearEvolutionCacheEvent($evolution));
        });

        static::deleted(function ($evolution) {
            event(new ClearEvolutionCacheEvent($evolution));
        });
    }

    /**
     * Relacionamento com ResidentObserver.
     */
    public function resident(): belongsTo
    {
        return $this->belongsTo(Resident::class, 'resident_id');
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    /**
     * Relacionamento com Tenant.
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}
