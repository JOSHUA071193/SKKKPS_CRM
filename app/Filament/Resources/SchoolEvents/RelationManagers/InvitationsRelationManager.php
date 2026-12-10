<?php

namespace App\Filament\Resources\SchoolEvents\RelationManagers;

use App\Models\EventInvitation;
use App\Support\Phone;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/**
 * Daftar undangan per acara. Di hari-H, tim PMB menandai siapa yang hadir
 * (status "Hadir" → status lead naik ke "Hadir acara" dan mendapat pesan H+1).
 */
class InvitationsRelationManager extends RelationManager
{
    protected static string $relationship = 'invitations';

    protected static ?string $title = 'Peserta / undangan';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('lead'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('lead.parent_name')
                    ->label('Orang tua')
                    ->searchable(),
                TextColumn::make('lead.whatsapp')
                    ->label('WhatsApp')
                    ->formatStateUsing(fn (?string $state) => Phone::display($state)),
                TextColumn::make('lead.levels')
                    ->label('Jenjang')
                    ->badge(),
                SelectColumn::make('status')
                    ->options(config('crm.invitation_statuses'))
                    ->selectablePlaceholder(false),
                TextColumn::make('attended_at')
                    ->label('Waktu hadir')
                    ->dateTime('d M H:i')
                    ->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('status')->options(config('crm.invitation_statuses')),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('markAttended')
                        ->label('Tandai hadir')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->action(function (Collection $records) {
                            // save() per record agar event model (naik status lead) berjalan.
                            $records->each(fn (EventInvitation $i) => $i->update(['status' => 'hadir']));

                            Notification::make()->title($records->count().' peserta ditandai hadir')->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('markAbsent')
                        ->label('Tandai tidak hadir')
                        ->icon(Heroicon::OutlinedXMark)
                        ->color('gray')
                        ->action(fn (Collection $records) => $records->each(fn (EventInvitation $i) => $i->update(['status' => 'tidak_hadir'])))
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }
}
