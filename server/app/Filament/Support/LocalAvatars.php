<?php

namespace App\Filament\Support;

use App\Support\Ui\LocalAvatars as BaseLocalAvatars;
use Filament\AvatarProviders\Contracts\AvatarProvider;
use Illuminate\Database\Eloquent\Model;

/**
 * Initials in a coloured circle for people without a photo, drawn here. Filament's default asks ui-avatars.com for
 * the picture, which sends every signed-in person's name to an outside website on every page.
 */
final class LocalAvatars extends BaseLocalAvatars implements AvatarProvider
{
    public function get(Model $record): string
    {
        $name = trim((string) filament()->getNameForDefaultAvatar($record));

        return self::svgDataUri($name);
    }
}
