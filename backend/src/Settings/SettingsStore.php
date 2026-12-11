<?php

declare(strict_types=1);

namespace App\Settings;

use App\Entity\MarketplaceSettings;
use App\Entity\SiteSettings;
use App\Entity\SmtpSettings;
use Doctrine\ORM\EntityManagerInterface;

/** Accès aux réglages (une ligne par type, créée avec les valeurs par défaut au premier accès). */
final readonly class SettingsStore
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {
    }

    public function site(): SiteSettings
    {
        return $this->singleton(SiteSettings::class);
    }

    public function marketplace(): MarketplaceSettings
    {
        return $this->singleton(MarketplaceSettings::class);
    }

    public function smtp(): SmtpSettings
    {
        return $this->singleton(SmtpSettings::class);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function singleton(string $class): object
    {
        $settings = $this->em->getRepository($class)->findOneBy([]);
        if (null === $settings) {
            $settings = new $class();
            $this->em->persist($settings);
            $this->em->flush();
        }

        return $settings;
    }
}
