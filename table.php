<?php

namespace App\Filament\App\Resources\ResidentEvolutions\Tables;

use App\Enums\Evolutions\EvolutionScore;
use App\Filament\App\Actions\GenerateResidentEvolutionsPdfAction;
use App\Filament\App\Actions\GenerateServiceDeliveryPdfAction;
use App\Models\ResidentEvolution;
use App\Models\Unit;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class ResidentEvolutionTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->striped()
            ->headerActions([
                ActionGroup::make([
                    GenerateServiceDeliveryPdfAction::make(),
                    GenerateResidentEvolutionsPdfAction::make(),
                ])->label('Relatórios')
                    ->color(Color::Orange)
                    ->icon('heroicon-o-document-arrow-down')
                    ->outlined()
                    ->button(),
            ])
            ->groups([
                Group::make('resident.name')
                    ->label('Residente'),
                Group::make('evaluator.name')
                    ->label('Avaliador'),
                Group::make('work_shift')
                    ->label('Turno')
                    ->getTitleFromRecordUsing(fn (ResidentEvolution $record): string => $record->work_shift->getLabel()),
            ])
            ->columns([
                ImageColumn::make('resident.avatar_url')
                    ->label('Avatar')
                    ->circular(),
                TextColumn::make('resident.name')
                    ->label('Nome do Residente')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('work_shift')
                    ->label('Turno')
                    ->badge()
                    ->color(fn ($state) => $state?->getColor() ?? 'gray')
                    ->icon(fn ($state) => $state?->getIcon() ?? 'heroicon-o-question-mark-circle')
                    ->formatStateUsing(fn ($state) => $state?->getLabel() ?? 'Erro!'),
                TextColumn::make('evaluation_score')
                    ->label('Pontuação')
                    ->searchable()
                    ->badge()
                    ->sortable()
                    ->icon(fn ($record) => EvolutionScore::from((int) $record->evaluation_score)->getIcon())
                    ->color(fn ($record) => EvolutionScore::from((int) $record->evaluation_score)->getColor())
                    ->formatStateUsing(fn ($record) => EvolutionScore::from((int) $record->evaluation_score)->getLabel()),
                TextColumn::make('evaluator.name')
                    ->label('Avaliador')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Data do Registro')
                    ->date('d/m/Y - H:i')
                    ->sortable()
                    ->searchable(),
            ])->defaultSort('created_at', 'DESC')
            ->modifyQueryUsing(fn (Builder $query) => $query->whereHas('resident', fn ($query) => $query
                ->where('unit_id', session('current_unit_id'))
            ))->
            filters([
                Filter::make('created')
                    ->schema([
                        DatePicker::make('created_from')
                            ->label('Desde'),
                        DatePicker::make('created_until')
                            ->label('Até'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['created_from'],
                                fn (Builder $query, $date): Builder => $query->whereDate('created_at', '>=', $date),
                            )
                            ->when(
                                $data['created_until'],
                                fn (Builder $query, $date): Builder => $query->whereDate('created_at', '<=', $date),
                            );
                    }),
                SelectFilter::make('work_shift')
                    ->label('Turno')
                    ->options([
                        'full'  => 'Integral',
                        'day'   => 'Diurno',
                        'night' => 'Noturno',
                    ]),
                Filter::make('score')
                    ->schema([
                        Select::make('evaluation_score')
                            ->label('Media da avaliação')
                            ->options([
                                ''    => 'Todos',
                                '0-3' => 'Péssimo',
                                '3-5' => 'Ruim',
                                '5-7' => 'Atenção',
                                '7-9' => 'Bom',
                                '10'  => 'Ótimo',
                            ])->selectablePlaceholder(false),
                    ])->query(function (Builder $query, array $data): Builder {
                        if (! empty($data['evaluation_score'])) {
                            return $query->where('evaluation_score', $data['evaluation_score']);
                        }

                        return $query;
                    }),
                SelectFilter::make('user_id')
                    ->label('Avaliador')
                    ->relationship('evaluator', 'name', modifyQueryUsing: fn ($query) => $query
                        ->whereRelation('tenants', 'tenants.id', Filament::getTenant()->id))
                    ->multiple()
                    ->preload()
                    ->selectablePlaceholder(false),
                TrashedFilter::make(),
            ], layout: FiltersLayout::Modal)
                ->filtersFormWidth(Width::Medium)
                ->filtersFormColumns(1)
                ->persistFiltersInSession()
                ->filtersTriggerAction(
                    fn (Action $action) => $action
                        ->button()
                        ->label('Filtros')
                        ->slideOver()
                )
                ->recordActions([
                    EditAction::make()
                        ->color('sky')
                        ->button()
                        ->outlined()
                        ->visible(fn (ResidentEvolution $record) => Gate::allows('edit_evolution', $record)),
                    ActionGroup::make([
                        Action::make('generate-pdf.resident-evolution')
                            ->label('Relatório de evolução')
                            ->color('soft-green')
                            ->icon('heroicon-o-document-arrow-down')
                            ->visible(fn (ResidentEvolution $record) => Gate::allows('export_evolution', $record))
                            ->url(fn (Model $record) => route('generate-pdf.resident-evolution', $record->hash_key))->openUrlInNewTab(),
                        Action::make('Mudar data de registro')
                            ->label('Alterar data')
                            ->modalHeading(fn (ResidentEvolution $record) => 'Esta função altera a data de registro da evolução do residente '.$record->resident->name.', registrado na data de '.$record->created_at->format('d\/m\/Y'))
                            ->color(Color::Orange)
                            ->modalWidth(Width::Small)
                            ->icon('heroicon-o-clock')
                            ->schema([
                                DatePicker::make('created_at')
                                    ->label('Nova data de Registro')
                                    ->default(fn (ResidentEvolution $record) => $record->created_at)
                                    ->required(),
                                Textarea::make('justification')
                                    ->label('Justificativa')
                                    ->required(),
                            ])
                            ->action(function (array $data, ResidentEvolution $record): void {
                                if (isset($record->change_justification) && is_array($record->change_justification)) {
                                    $justification = $record->change_justification;
                                } else {
                                    $justification = [];
                                }

                                $justification[] = [
                                    'old_created_at' => $record->created_at,
                                    'new_created_at' => Carbon::make($data['created_at'])->toDateTimeLocalString(),
                                    'justification'  => $data['justification'],
                                    'user_id'        => auth()->user()->id,
                                ];
                                $record->created_at = $data['created_at'];
                                $record->change_justification = $justification;
                                $record->save();
                            }),

                        RestoreAction::make(),
                        DeleteAction::make()
                            ->color(Color::Red)
                            ->visible(fn (ResidentEvolution $record) => Gate::allows('delete_evolution', Unit::find(session('current_unit_id')))),
                    ])
                        ->dropdown()
                        ->button()
                        ->icon('heroicon-o-squares-plus')
                        ->outlined()
                        ->color(Color::Teal),
                ]);

    }
}
