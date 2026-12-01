<?php

namespace App\Support;

use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;

/**
 * La liste plate des adresses que le menu latéral affiche *en ce moment* à l'utilisateur connecté,
 * pour que la recherche de lien n'ait rien à deviner.
 *
 * La source est le point important : `Filament::getNavigation()` est exactement le tableau que la
 * vue du sidebar parcourt, déjà filtré par `isVisible()` — donc par les politiques. Une recherche
 * qui reconstituerait sa propre liste depuis les classes de ressources promettrait des écrans que
 * l'agent n'a pas le droit d'ouvrir, et lui offrirait un 403 pour seul résultat.
 */
class PanelNavigationIndex
{
    /**
     * @return list<array{label: string, group: string, url: string}>
     */
    public static function links(): array
    {
        return self::flatten(Filament::getNavigation());
    }

    /**
     * @param  array<NavigationGroup>  $groups
     * @return list<array{label: string, group: string, url: string}>
     */
    public static function flatten(array $groups): array
    {
        $links = [];

        foreach ($groups as $group) {
            $groupLabel = trim((string) $group->getLabel());

            foreach ($group->getItems() as $item) {
                self::append($links, $item, $groupLabel);

                foreach ($item->getChildItems() as $child) {
                    self::append($links, $child, $groupLabel);
                }
            }
        }

        return $links;
    }

    /**
     * @param  list<array{label: string, group: string, url: string}>  $links
     */
    private static function append(array &$links, NavigationItem $item, string $groupLabel): void
    {
        $label = trim((string) $item->getLabel());
        $url = $item->getUrl();

        // Une entrée sans adresse n'est pas un lien : la proposer aboutirait à un écran vide,
        // ou à un clic qui ne fait rien — exactement ce que cette recherche vient éviter.
        if ($label === '' || ! is_string($url) || $url === '') {
            return;
        }

        $links[] = ['label' => $label, 'group' => $groupLabel, 'url' => $url];
    }
}
