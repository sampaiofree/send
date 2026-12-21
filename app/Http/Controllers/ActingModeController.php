<?php

namespace App\Http\Controllers;

use App\Actions\Authorization\SwitchActingMode;
use App\Services\Tenancy\TenantContext;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class ActingModeController
{
    public function __invoke(Request $request, TenantContext $context, SwitchActingMode $switch): RedirectResponse
    {
        abort_unless($context->isOwner(), 403);
        $home = '/app/'.$context->tenant()->slug;
        try {
            $data = $request->validate(['mode' => ['required', 'string', 'regex:/^(full|[1-9][0-9]{0,18})$/D'], 'stamp' => 'required|string']);
            $switch->execute($request->user(), $data['mode'] === 'full' ? null : (int) $data['mode'], $data['stamp']);
        } catch (ValidationException $error) {
            Notification::make()->warning()->title('Modo de atuação mantido')->body($error->validator->errors()->first())->send();

            return redirect($home);
        }

        $path = $request->input('return_to');
        if (is_string($path) && str_starts_with($path, $home.'/') && preg_match('~^/app/[\w-]+/[\w/-]+$~D', $path)) {
            // Let the destination's own policies decide whether it can still be opened.
            return redirect($path)->with('acting_destination', $path);
        }

        return redirect($home);
    }
}
