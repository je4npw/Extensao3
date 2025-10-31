<?php

namespace App\Services;

use App\Enums\Users\WorkShift;
use App\Models\Activity;
use App\Models\ResidentEvolution;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Service class responsible for handling resident evolution calculations and evaluations.
 * Provides methods to calculate various scores and metrics related to resident activities,
 * medications, and participation levels.
 */
class EvolutionService
{
    public function __construct() {}

    /**
     * Calculates the overall evaluation score for a resident evolution.
     * For day shift, considers multiple factors including medication, participation, hygiene, etc.
     * For night shift, focuses on medication, participation note, and sleep quality if available.
     *
     * @param  ResidentEvolution  $residentEvolution  The evolution record to evaluate
     * @return float The calculated evaluation score (rounded to 2 decimal places)
     */
    public function calculateEvaluationScore(ResidentEvolution $residentEvolution): float
    {
        $shift = $residentEvolution->resident->unit->use_integral_shift
            ? 'full'
            : $residentEvolution->work_shift->value;

        Log::info('Shift: '.$shift);

        // Mapeia os campos avaliados por turno
        $shiftMetrics = [
            'day' => [
                'medication_level',
                'engagement_score',
                'participation_level',
                'hygiene_level',
                'tiding_level',
                'feeding_level',
                'physical_activity_level',
                'social_interaction_level',
                'humor_level',
            ],
            'night' => [
                'engagement_score',
                'medication_level',
                'sleep_quality_level',
            ],
            'full' => [
                'medication_level',
                'engagement_score',
                'participation_level',
                'hygiene_level',
                'tiding_level',
                'feeding_level',
                'physical_activity_level',
                'social_interaction_level',
                'humor_level',
                'sleep_quality_level',
            ],
        ];

        // Define quais métricas usar de acordo com o turno
        $metrics = $shiftMetrics[$shift] ?? $shiftMetrics['day'];

        // Extrai valores válidos
        $values = collect($metrics)
            ->map(fn ($field) => $residentEvolution->{$field})
            ->filter(fn ($value) => ! is_null($value));

        // Calcula média
        return $values->count() > 0
            ? round($values->avg(), 2)
            : 0.00;
    }

    /**
     * Calculates the medication level score based on taken medications during the shift period.
     * Scores are weighted: 'SIM' = 1, 'PARCIAL' = 0.5, others = 0
     *
     * @param  ResidentEvolution  $residentEvolution  The evolution record to evaluate
     * @return float|null The calculated medication score (0-10) or null if no medications
     */
    public function calculateMedicationLevel(ResidentEvolution $residentEvolution): ?float
    {
        $createdAt = $residentEvolution->created_at?->format('Y-m-d') ?? now()->format('Y-m-d');

        $dates = $this->calculateShiftPeriod($residentEvolution->work_shift
            ?? $residentEvolution->evaluator->work_shift->value, $createdAt);

        $takenMedications = $residentEvolution->resident?->takenMedications()
            ->whereBetween('taken_at', [$dates['start'], $dates['end']])
            ->get();

        if ($takenMedications?->isEmpty() || is_null($takenMedications)) {
            return null;
        }

        $totalMedicationsTaken = $takenMedications->sum(fn ($item) => match ($item['was_taken']) {
            'SIM'     => 1,
            'PARCIAL' => 0.5,
            default   => 0,
        });

        return ($totalMedicationsTaken / $takenMedications->count()) * 10;
    }

    /**
     * @param  ResidentEvolution  $residentEvolution  The evolution record to evaluate
     * @return float|null The calculated participation score or null if no activities
     */
    public function calculateParticipationScore(ResidentEvolution $residentEvolution): ?float
    {
        $dates = $this->calculateShiftPeriod($residentEvolution->work_shift, $residentEvolution->created_at);

        $allActivitiesWithResidents = $this->getActivitiesForEvolutionScore($dates);

        if ($allActivitiesWithResidents->doesntExist()) {
            return null;
        }

        $participatedActivities = (clone $allActivitiesWithResidents)
            ->where('status', 'REALIZADA')
            ->whereJsonContains('residents', $residentEvolution->resident->id);

        if ($participatedActivities->doesntExist()) {
            return 0;
        }

        return ($participatedActivities->count() / $allActivitiesWithResidents->count()) * 10 ?? 0;
    }

    /**
     * Determines the time period for the work shift based on evolution record.
     *
     * @param  WorkShift|null  $shift  The evolution record
     * @param  string|null  $date  The evolution record
     * @return array Array containing shift type, start time, and end time
     */
    public function calculateShiftPeriod(?WorkShift $shift = null, ?string $date = null): array
    {
        $theDate = Carbon::parse($date) ?? Carbon::now();

        $unit = Unit::find(session('current_unit_id'));

        $currentShift = $shift ?? auth()?->user()?->work_shift;

        // Se a unidade usar o turno integral, retorna o dia inteiro
        if ($unit->use_integral_shift) {
            return [
                'shift' => 'full',
                'start' => $theDate->copy()->startOfDay(),
                'end'   => $theDate->copy()->endOfDay(),
            ];
        }

        // Configurações padrão para unidades que usam turnos personalizados
        $defaults = [
            'day'   => ['08:00:00', '20:00:00'],
            'night' => ['20:00:00', '08:00:00'],
            'full'  => ['00:00:00', '24:00:00'],
        ];

        // Configurações da unidade
        $customs = [
            'day'   => [$unit->day_work_shift_starts_at, $unit->day_work_shift_ends_at],
            'night' => [$unit->night_work_shift_starts_at, $unit->night_work_shift_ends_at],
        ];

        if (! in_array($currentShift->value, ['day', 'night'])) {
            return [
                'shift' => 'full',
                'start' => $theDate->copy()->startOfDay(),
                'end'   => $theDate->copy()->endOfDay(),
            ];
        }

        [$start, $end] = $customs[$currentShift->value];

        // Usa personalizado se existir, senão cai no default
        $start = $start ? Carbon::createFromFormat('H:i:s', $start)
            : $this->defaultTime($theDate, $defaults[$currentShift][0], $currentShift === 'night', true);

        $end = $end ? Carbon::createFromFormat('H:i:s', $end)
            : $this->defaultTime($theDate, $defaults[$currentShift][1], $currentShift === 'night', false);

        return [
            'shift' => $currentShift,
            'start' => $currentShift->value == 'night' ? $start->copy()->subDay() : $start,
            'end'   => $end,
        ];
    }

    private function defaultTime(Carbon $now, string $time, bool $isNight, bool $isStart): Carbon
    {
        [$hour, $minute] = explode(':', substr($time, 0, 5)); // ignora segundos
        $date = $now->copy()->setTime($hour, $minute);

        // Só o início da noite precisa "voltar um dia"
        if ($isNight && $isStart) {
            $date->subDay();
        }

        return $date;
    }

    public function getActivitiesForEvolutionScore($dates): Builder
    {
        return Activity::query()
            ->where('unit_id', session('current_unit_id'))
            ->where('have_residents', true)
            ->whereBetween('starts_at', [$dates['start'], $dates['end']])
            ->with('activityType')
            ->orderBy('starts_at');
    }
}
