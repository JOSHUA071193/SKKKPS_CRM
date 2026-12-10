<?php

namespace App\Filament\Resources\ScheduledMessages;

use App\Filament\Resources\ScheduledMessages\Pages\ListScheduledMessages;
use App\Filament\Resources\ScheduledMessages\Tables\ScheduledMessagesTable;
use App\Models\ScheduledMessage;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/** Monitoring antrian & riwayat pesan WhatsApp (hanya-baca). */
class ScheduledMessageResource extends Resource
{
    protected static ?string $model = ScheduledMessage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|UnitEnum|null $navigationGroup = 'WhatsApp';

    protected static ?string $navigationLabel = 'Antrian pesan';

    protected static ?string $modelLabel = 'pesan';

    protected static ?string $pluralModelLabel = 'antrian pesan';

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return ScheduledMessagesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListScheduledMessages::route('/'),
        ];
    }
}
