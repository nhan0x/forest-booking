<?php

namespace App\Shared\Concerns;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Business-rule errors thrown by application services (duplicate clip, KOC clash…) are not tied to a modal field,
 * so show them as a notification and keep the modal open instead of failing silently.
 */
final class ReportsActionErrors
{
    public static function run(Action $action, callable $callback): mixed
    {
        try {
            return $callback();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Chưa lưu được')->body(collect($e->errors())->flatten()->implode("\n"))->persistent()->send();
            $action->halt();
        }

        return null;
    }
}
