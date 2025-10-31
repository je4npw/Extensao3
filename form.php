<?php

namespace App\Filament\App\Resources\ResidentEvolutions\Schemas;

use App\Facades\Component;
use App\Facades\EvolutionService;
use App\Models\Activity;
use App\Models\TakenMedication;
use Filament\Forms\Components\Slider;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class ResidentEvolutionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Residente: ')
                    ->compact()
                    ->description('Selecione um dos residentes na lista ou use a pesquisa.')
                    ->schema([
                        Grid::make()
                            ->columns([
                                'sm' => 1,
                                'xl' => 3,
                            ])
                            ->schema([
                                Component::getWorkShiftSelect(),
                                Component::getResidentSelectForEvolution('resident_id'),
                                TextInput::make('resident_name')
                                    ->label('Nome')
                                    ->readOnly()
                                    ->hidden(fn () => is_null($schema->getRecord())),
                                TextInput::make('unit_name')
                                    ->label('Unidade')
                                    ->reactive()
                                    ->hidden(fn ($get) => is_null($get('resident_id')))
                                    ->disabled()
                                    ->dehydrated()
                                    ->grow(false),
                            ]),
                    ])->columnSpanFull(),
                Section::make('Rotinas: ')
                    ->compact()
                    ->columns(1)
                    ->hidden(fn ($get) => is_null($get('resident_id')))
                    ->description('Tomadas de medicação e participação nas atividades propostas no cronograma (se houver durante o turno).')
                    ->schema([
                        View::make('filament.tables.taken-medication-for-evolution')
                            ->reactive()
                            ->visible(function ($get) {
                                $resident = $get('resident_id');
                                $collection = TakenMedication::where('resident_id', $resident)
                                    ->whereBetween('taken_at', [now()->startOfDay(), now()->endOfDay()]);

                                return $collection->count() > 0;
                            })
                            ->extraAttributes(fn ($get) => ['residentId' => $get('resident_id'),
                                'work_shift'                             => $get('work_shift'), ]),
                        View::make('filament.tables.activities-for-evolution')
                            ->reactive()
                            ->extraAttributes(fn ($get) => [
                                'residentId' => $get('resident_id'),
                                'shift'      => $get('work_shift'),
                            ]),
                        Section::make('Nível de Adesão')
                            ->icon('heroicon-m-chat-bubble-oval-left-ellipsis')
                            ->visible(function ($get) {
                                $resident = $get('resident_id');
                                $btw = EvolutionService::calculateShiftPeriod();
                                $collection = Activity::whereJsonContains('residents', $resident)
                                    ->whereBetween('starts_at', [$btw['start'], $btw['end']]);

                                return $collection->count() > 0;
                            })
                            ->iconColor('giter-orange')
                            ->description('Nível de adesão e atividades propostas no cronograma')
                            ->aside()
                            ->schema([
                                Slider::make('participation_level')
                                    ->label('Participação do residente')
                                    ->range(minValue: 0, maxValue: 10)
                                    ->step(1)
                                    ->default(6)
                                    ->fillTrack()
                                    ->tooltips()
                                    ->pips(Slider\Enums\PipsMode::Steps, density: 10),
                            ]),
                    ])->columnSpanFull(),
                Section::make('Evolução Diurna: ')
                    ->live()
                    ->visible(fn ($get, $record) => in_array($get('work_shift'), ['day', 'full']) && $get('resident_id'))
                    ->compact()
                    ->columns([
                        'sm' => 1,
                        'xl' => 3,
                    ])->schema([
                        Section::make('Higiene pessoal')
                            ->compact()
                            ->icon('heroicon-m-chat-bubble-oval-left-ellipsis')
                            ->iconColor('giter-orange')
                            ->description('Desempenho do residente referente ao seu
                            auto-cuidado. Ex: banho, escovação dos dentes, barba, unhas, odores, etc.')
                            ->aside()
                            ->schema([
                                Slider::make('hygiene_level')
                                    ->label('Nota para a higiene pessoal do residente')
                                    ->range(minValue: 0, maxValue: 10)
                                    ->step(1)
                                    ->default(6)
                                    ->fillTrack()
                                    ->tooltips()
                                    ->pips(Slider\Enums\PipsMode::Steps, density: 10),
                            ])->columnSpanFull(),
                        Section::make('Organização')
                            ->compact()
                            ->icon('heroicon-m-chat-bubble-oval-left-ellipsis')
                            ->iconColor('giter-orange')
                            ->description('Avalie as condições de organização e limpeza do ambiente
                             e de pertences pessoais do residente.')
                            ->aside()
                            ->schema([
                                Slider::make('tiding_level')
                                    ->label('Nota para a organização pessoal do residente')
                                    ->range(minValue: 0, maxValue: 10)
                                    ->step(1)
                                    ->default(6)
                                    ->fillTrack()
                                    ->tooltips()
                                    ->pips(Slider\Enums\PipsMode::Steps, density: 10),
                            ])->columnSpanFull(),
                        Section::make('Alimentação')
                            ->compact()
                            ->icon('heroicon-m-chat-bubble-oval-left-ellipsis')
                            ->iconColor('giter-orange')
                            ->description('Avalie a alimentação do residente. Analize o apetite,
                             consumo alimentar, etc.')
                            ->aside()
                            ->schema([
                                Slider::make('feeding_level')
                                    ->label('Nota para a alimentação do residente')
                                    ->range(minValue: 0, maxValue: 10)
                                    ->step(1)
                                    ->default(6)
                                    ->fillTrack()
                                    ->tooltips()
                                    ->pips(Slider\Enums\PipsMode::Steps, density: 10),
                            ])->columnSpanFull(),
                        Section::make('Prática de atividade física')
                            ->compact()
                            ->icon('heroicon-m-chat-bubble-oval-left-ellipsis')
                            ->iconColor('giter-orange')
                            ->description('Avaliação da participação em atividades físicas')
                            ->aside()
                            ->schema([
                                Slider::make('physical_activity_level')
                                    ->label('Nota para a prática de atividades físicas')
                                    ->range(minValue: 0, maxValue: 10)
                                    ->step(1)
                                    ->default(6)
                                    ->fillTrack()
                                    ->tooltips()
                                    ->pips(Slider\Enums\PipsMode::Steps, density: 10),
                            ])->columnSpanFull(),
                        Section::make('Interação social')
                            ->compact()
                            ->icon('heroicon-m-chat-bubble-oval-left-ellipsis')
                            ->iconColor('giter-orange')
                            ->description('Avaliação da interação com outros residentes e funcionários')
                            ->aside()
                            ->schema([
                                Slider::make('social_interaction_level')
                                    ->label('Nota para a interação social do residente')
                                    ->range(minValue: 0, maxValue: 10)
                                    ->step(1)
                                    ->default(6)
                                    ->fillTrack()
                                    ->tooltips()
                                    ->pips(Slider\Enums\PipsMode::Steps, density: 10),
                            ])->columnSpanFull(),
                        Section::make('Estado de humor')
                            ->compact()
                            ->icon('heroicon-m-chat-bubble-oval-left-ellipsis')
                            ->iconColor('giter-orange')
                            ->description('Avalie o estado emocional do morador durante o dia. Uma nota menor
                             significa sentimentos negativos; nota maior, sentimentos positivos')
                            ->aside()
                            ->schema([
                                Slider::make('humor_level')
                                    ->label('Nota para o estado de humor do residente')
                                    ->range(minValue: 0, maxValue: 10)
                                    ->step(1)
                                    ->default(6)
                                    ->fillTrack()
                                    ->tooltips()
                                    ->pips(Slider\Enums\PipsMode::Steps, density: 10),
                            ])->columnSpanFull(),
                    ])->columnSpanFull(),
                Section::make('Evolução Noturna:')
                    ->live()
                    ->visible(fn ($get, $record) => in_array($get('work_shift'), ['night', 'full']) && $get('resident_id'))
                    ->compact()
                    ->columns([
                        'sm' => 1,
                        'xl' => 3,
                    ])
                    ->schema([
                        Section::make('Qualidade do sono')
                            ->compact()
                            ->icon('heroicon-m-chat-bubble-oval-left-ellipsis')
                            ->iconColor('giter-orange')
                            ->description('Avalie o ciclo de sono do residente: dormiu bem ou mal à noite,
                            inverteu os períodos de sono, sem sono, etc.')
                            ->aside()
                            ->schema([
                                Slider::make('sleep_quality_level')
                                    ->label('Nota para a qualidade de sono do residente')
                                    ->range(minValue: 0, maxValue: 10)
                                    ->step(1)
                                    ->default(6)
                                    ->fillTrack()
                                    ->tooltips()
                                    ->pips(Slider\Enums\PipsMode::Steps, density: 10),
                            ])->columnSpanFull(),
                    ])->columnSpanFull(),
                Section::make('Logs de alterações')
                    ->collapsible()
                    ->collapsed(true)
                    ->compact()
                    ->columns(1)
                    ->schema([
                        View::make('filament.tables.updates-logs'),
                    ])->columnSpanFull(),
            ]);
    }
}
