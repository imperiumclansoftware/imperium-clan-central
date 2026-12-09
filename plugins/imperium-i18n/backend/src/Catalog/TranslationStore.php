<?php

declare(strict_types=1);

namespace Plugin\Imperium\I18n\Catalog;

use Doctrine\ORM\EntityManagerInterface;
use Plugin\Imperium\I18n\Entity\I18nSettings;
use Plugin\Imperium\I18n\Entity\Translation;
use Plugin\Imperium\I18n\Entity\TranslationOrigin;
use Symfony\Contracts\Service\ResetInterface;

/** Traductions et réglages en base. Toute écriture incrémente la révision (invalidation des catalogues en cache). */
final class TranslationStore implements ResetInterface
{
    private ?I18nSettings $settings = null;

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function settings(): I18nSettings
    {
        if (null === $this->settings) {
            $settings = $this->em->getRepository(I18nSettings::class)->findOneBy([]);
            if (null === $settings) {
                $settings = new I18nSettings();
                $this->em->persist($settings);
                $this->em->flush();
            }
            $this->settings = $settings;
        }

        return $this->settings;
    }

    /** @return array<string, Translation> texte source → traduction de l'instance */
    public function rows(string $domain, string $locale): array
    {
        /** @var list<Translation> $rows */
        $rows = $this->em->getRepository(Translation::class)->findBy(['domain' => $domain, 'locale' => $locale]);
        $out = [];
        foreach ($rows as $row) {
            $out[$row->getSource()] = $row;
        }

        return $out;
    }

    /** @return array<string, array<string, string>> domaine → (texte source → traduction) pour une langue */
    public function catalogs(string $locale): array
    {
        /** @var list<array{domain: string, source: string, translation: string}> $rows */
        $rows = $this->em->createQueryBuilder()->select('t.domain, t.source, t.translation')->from(Translation::class, 't')
            ->where('t.locale = :locale')->setParameter('locale', $locale)->getQuery()->getArrayResult();
        $out = [];
        foreach ($rows as $row) {
            $out[$row['domain']][$row['source']] = $row['translation'];
        }

        return $out;
    }

    /**
     * Enregistre (ou efface si vide) une traduction. Une traduction saisie à la main n'est jamais écrasée par un import.
     *
     * @return bool vrai si la base a changé
     */
    public function put(string $domain, string $locale, string $source, string $translation, TranslationOrigin $origin, ?string $by): bool
    {
        $row = $this->em->getRepository(Translation::class)->findOneBy(['domain' => $domain, 'locale' => $locale, 'sourceHash' => Translation::hash($source)]);
        if ('' === $translation) {
            if (null === $row) {
                return false;
            }
            $this->em->remove($row);
        } elseif (null === $row) {
            $this->em->persist(new Translation($domain, $locale, $source, $translation, $origin, $by));
        } elseif (TranslationOrigin::Market === $origin && TranslationOrigin::Manual === $row->getOrigin()) {
            return false;
        } elseif ($row->getTranslation() !== $translation || $row->getOrigin() !== $origin) {
            $row->change($translation, $origin, $by);
        } else {
            return false;
        }

        return true;
    }

    /** Valide les écritures et invalide les catalogues en cache. */
    public function commit(): void
    {
        $this->settings()->touch();
        $this->em->flush();
    }

    public function reset(): void
    {
        $this->settings = null;
    }
}
