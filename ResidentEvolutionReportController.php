<?php

namespace App\Http\Controllers\Reports;

use App\Jobs\GenerateResidentEvolutionPdfJob;
use App\Models\ResidentEvolution;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class ResidentEvolutionReportController extends CommonReportController
{
    use AuthorizesRequests;

    public function residentEvolutionPdf($hash_key): mixed
    {
        $record = ResidentEvolution::where('hash_key', $hash_key)->firstOrFail();
        [$resident, $tenant] = $this->validatePdfData($record);

        $evaluator = User::find($record->user_id);

        return $this->generateResidentEvolutionPdf($record, $resident, $tenant, $evaluator);
    }

    /**
     * @param  string|null  $service_delivery_model
     * @param  string|null  $service_delivery_model_key
     */
    public function residentEvolutionsByPeriod(
        string $resident_key,
        string $evolution_key,
        string $from_date,
        string $to_date,
        ?bool $include_day_shift,
        ?bool $include_night_shift,
        ?bool $print_charts,
        ?bool $group_charts,
        ?bool $include_daily_events,
        ?bool $include_interferences,
        ?string $resume_observations = null
    ): Response {
        GenerateResidentEvolutionPdfJob::dispatch(
            auth()->id(),
            $resident_key,
            $evolution_key,
            $from_date,
            $to_date,
            $include_day_shift,
            $include_night_shift,
            $print_charts,
            $group_charts,
            $include_daily_events,
            $include_interferences,
            $resume_observations
        );

        return response()->noContent();
    }

    public function downloadPdf($path)
    {
        $disk = 'private';

        if (! Storage::disk($disk)->exists($path)) {
            abort(404, 'Arquivo não encontrado');
        }

        $fullPath = Storage::disk($disk)->path($path);

        return response()->file($fullPath, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.basename($path).'"',
        ]);

    }

    public function cleanupDownloadedFile($path)
    {
        if (Storage::exists($path)) {
            Storage::delete($path);

            return response()->json(['success' => true]);
        }

        return response()->json(['success' => false, 'message' => 'Arquivo não encontrado']);
    }

    protected function generateResidentEvolutionPdf($record, $resident, $tenant, $evaluator)
    {
        $createdAt = $record->created_at->format('Y-m-d');

        $pdfName = 'Evolução '.$resident->name.' '.$createdAt.'.pdf';

        $dailyEvents = $resident->dailyEvents()->whereDate('created_at', $createdAt)->get();
        $interferences = $resident->interferences()->whereDate('created_at', $createdAt)->get();

        $data = [
            'record'          => $record,
            'tenant'          => $tenant,
            'evaluator'       => $evaluator,
            'residence_time'  => $this->residenceTime($record->resident->currentReception()->reception_date),
            'created_at'      => $this->createdDate($record->created_at),
            'take_medication' => $this->takeMedication($record->take_medication),
            'events'          => $dailyEvents,
            'interferences'   => $interferences,
            'senior_manager'  => $resident->unit->seniorManager->name,
            'subheader_data'  => $this->generateSubHeaderData($resident),
        ];

        return Pdf::loadView('reports.resident_evolution', $data)
            ->setOptions([
                'isHtml5ParserEnabled' => true,
                'isPhpEnabled'         => true,
                'isRemoteEnabled'      => true,
            ])->setPaper('A4')
            ->stream($pdfName);
    }

    public function calculateAveragesByShift(Collection $evolutions, string $shift = 'full'): array
    {
        $fieldsByShift = [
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
                'medication_level',
                'engagement_score',
                'participation_level',
                'sleep_quality_level',
            ],
        ];

        $fields = $fieldsByShift[$shift] ?? $fieldsByShift['full'];

        return $this->calculateAverages($evolutions, $fields);
    }

    public function calculateDayAverage(Collection $evolutions): array
    {
        return $this->calculateAveragesByShift($evolutions, 'day');
    }

    public function calculateNightAverage(Collection $evolutions): array
    {
        return $this->calculateAveragesByShift($evolutions, 'night');
    }

    public function calculateAllAverages(Collection $evolutions): array
    {
        return $this->calculateAveragesByShift($evolutions, 'full');
    }

    private function calculateAverages(Collection $evolutions, $fields): array
    {
        $averages = [];
        $validFields = []; // Para armazenar apenas campos com valores válidos na média geral

        foreach ($fields as $field) {
            $key = str_replace('_level', '_average', $field);
            $key = str_replace('_score', '_average', $key);

            // Calcula a média do campo
            $avgValue = $evolutions->avg($field);

            // Se a média for null ou zero, ignora o campo na média geral
            if (is_null($avgValue) || $avgValue == 0) {
                continue; // Pula este campo
            }

            $averages[$key] = number_format($avgValue, 2);
            $validFields[] = $avgValue;
        }

        // Calcula a média geral apenas com os campos válidos
        $averages['total_average'] = number_format(
            collect($validFields)->avg(),
            2
        );

        return $averages;
    }

    public function takeMedication($data): string
    {
        return match ($data) {
            'PART'  => 'Parcial, registrado nas observações.',
            'NO'    => 'Não',
            default => 'Sim',
        };
    }

    public function fillChartData($collection, string $shift): array
    {
        return $collection->reduce(function ($carry, $evo) use ($shift) {
            $carry['dates'][] = Carbon::parse($evo->created_at)->format('d/m/Y');

            // comum aos dois
            $carry['medicationLevels'][] = $evo->medication_level ?? 0;
            $carry['engagementScores'][] = $evo->engagement_score ?? 0;
            $carry['participationLevels'][] = $evo->participation_level ?? 0;

            if ($shift === 'day' || $shift === 'full') {
                $carry['hygieneLevels'][] = $evo->hygiene_level ?? 0;
                $carry['tidingLevels'][] = $evo->tiding_level ?? 0;
                $carry['feedingLevels'][] = $evo->feeding_level ?? 0;
                $carry['physicalActivityLevels'][] = $evo->physical_activity_level ?? 0;
                $carry['socialInteractionLevels'][] = $evo->social_interaction_level ?? 0;
                $carry['humorLevels'][] = $evo->humor_level ?? 0;
                $carry['evaluationScores'][] = $evo->evaluation_score ?? 0;
            }

            if ($shift === 'night' || $shift === 'full') {
                $carry['sleepQualityLevels'][] = $evo->sleep_quality_level ?? 0;
            }

            return $carry;
        }, [
            'dates'                   => [],
            'medicationLevels'        => [],
            'engagementScores'        => [],
            'participationLevels'     => [],
            'hygieneLevels'           => [],
            'tidingLevels'            => [],
            'feedingLevels'           => [],
            'physicalActivityLevels'  => [],
            'socialInteractionLevels' => [],
            'humorLevels'             => [],
            'evaluationScores'        => [],
            'sleepQualityLevels'      => [],
        ]);
    }

    public function createDataset(array $chartData, string $shift): array
    {
        $datasets = [];

        $map = [
            'medicationLevels'        => ['Medicação', 'rgba(201, 79, 79, .3)', 'rgb(201, 79, 79)'],
            'engagementScores'        => ['Engajamento', 'rgba(54, 49, 235, .3)', 'rgb(54, 49, 235)'],
            'participationLevels'     => ['Atividades', 'rgba(54, 162, 235, .3)', 'rgb(54, 162, 235)'],
            'hygieneLevels'           => ['Higiene', 'rgba(75, 192, 192, .3)', 'rgb(75, 192, 192)'],
            'tidingLevels'            => ['Organização', 'rgba(0, 255, 0, .3)', 'rgb(0, 255, 0)'],
            'feedingLevels'           => ['Alimentação', 'rgba(255, 205, 86, .3)', 'rgb(255, 205, 86)'],
            'physicalActivityLevels'  => ['Atividades físicas', 'rgba(124, 206, 0, .3)', 'rgb(124, 206, 0)'],
            'socialInteractionLevels' => ['Interação social', 'rgba(55, 42, 172, .3)', 'rgb(55, 42, 172)'],
            'humorLevels'             => ['Humor', 'rgba(138, 1, 148, .3)', 'rgb(138, 1, 148)'],
            'evaluationScores'        => ['Avaliação', 'rgba(255, 99, 132, .3)', 'rgb(255, 99, 132)'],
            'sleepQualityLevels'      => ['Qualidade do Sono', 'rgba(75, 0, 130, .3)', 'rgb(75, 0, 130)'],
        ];

        // Define quais métricas pertencem a cada turno
        $shiftMetrics = [
            'day' => [
                'medicationLevels',
                'engagementScores',
                'participationLevels',
                'hygieneLevels',
                'tidingLevels',
                'feedingLevels',
                'physicalActivityLevels',
                'socialInteractionLevels',
                'humorLevels',
                'evaluationScores',
            ],
            'night' => [
                'medicationLevels',
                'engagementScores',
                'participationNotes',
                'sleepQualityLevels',
            ],
            'full' => array_keys($map), // tudo
        ];

        foreach ($shiftMetrics[$shift] as $metric) {
            [$label, $bg, $border] = $map[$metric];
            $datasets[] = [
                'labels'          => $chartData['dates'],
                'data'            => $chartData[$metric],
                'label'           => $label,
                'backgroundColor' => $bg,
                'borderColor'     => $border,
            ];
        }

        return $datasets;
    }
}
