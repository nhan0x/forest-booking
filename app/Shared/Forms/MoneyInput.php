<?php

namespace App\Shared\Forms;

use Filament\Forms\Components\TextInput;
use Filament\Support\RawJs;

/**
 * VND amount field: shows 300.000 while typing so a missing or extra zero is easy to spot, saves 300000.
 */
final class MoneyInput
{
    public static function make(string $name): TextInput
    {
        return TextInput::make($name)
            ->mask(RawJs::make('$money($input, \',\', \'.\', 0)'))
            ->stripCharacters('.')
            ->numeric()
            ->minValue(0)
            ->suffix('đ')
            ->inputMode('numeric');
    }
}
