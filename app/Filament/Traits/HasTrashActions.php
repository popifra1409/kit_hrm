<?php

namespace App\Filament\Traits;

use Filament\Tables;
use Illuminate\Support\Facades\Gate;

/**
 * La corbeille en place, sur les ressources dont le modèle est `SoftDeletes`.
 *
 * Le point qui a coûté cher à vérifier : `RestoreAction` et `ForceDeleteAction` portent déjà une
 * condition `visible()` vendor basée sur `$record->trashed()` (filament/tables/src/Actions). Appeler
 * `->visible()` ici écraserait cette condition et montrerait « Restaurer » sur une ligne vivante.
 * C'est donc par `->authorize()` que passe la permission : il agit sur une property séparée
 * (`CanBeHidden::isAuthorized`), et il refuse l'exécution en plus de masquer le bouton.
 */
trait HasTrashActions
{
    /**
     * Ce regardeur a-t-il le droit de voir les lignes supprimées de cette ressource ?
     */
    public static function canViewTrashed(): bool
    {
        return Gate::check('viewTrashed', static::getModel());
    }

    /**
     * @return array<Tables\Filters\Filter>
     */
    public static function trashFilter(): array
    {
        return [
            Tables\Filters\TrashedFilter::make()
                ->visible(fn (): bool => static::canViewTrashed()),
        ];
    }

    /**
     * @return array<Tables\Actions\Action>
     */
    public static function trashActions(): array
    {
        return [
            Tables\Actions\RestoreAction::make()
                ->authorize('restore'),

            Tables\Actions\ForceDeleteAction::make()
                ->authorize('forceDelete'),
        ];
    }
}
