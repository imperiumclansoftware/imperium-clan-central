<?php

declare(strict_types=1);

namespace Plugin\Imperium\I18n\Controller;

use App\Controller\ApiErrors;
use App\Entity\User;
use Plugin\Imperium\I18n\Catalog\PackageCatalogs;

/** Outils communs aux contrôleurs du plugin (API montée par le cœur sous /api/ext/imperium.i18n). */
trait I18nApi
{
    use ApiErrors;

    public const string DOMAIN = 'imperium.i18n';

    protected function translationDomain(): string
    {
        return self::DOMAIN;
    }

    /** Nom affiché d'un domaine : le cœur, ou le nom du plugin traduit dans son propre domaine. */
    private function domainName(PackageCatalogs $packages, string $domain): string
    {
        if (PackageCatalogs::CORE === $domain) {
            return $this->trans('Cœur de l’application');
        }
        $name = $packages->domains()[$domain]['name'] ?? $domain;

        return $this->trans($name, [], $domain);
    }

    /** Auteur affiché d'une modification (pas d'identifiant interne). */
    private static function author(?User $user): ?string
    {
        return null !== $user ? mb_substr($user->getDisplayName(), 0, 180) : null;
    }
}
