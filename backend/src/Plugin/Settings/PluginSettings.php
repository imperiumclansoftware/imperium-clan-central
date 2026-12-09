<?php

declare(strict_types=1);

namespace App\Plugin\Settings;

use App\Entity\PluginSettingValue;
use App\I18n\Translator;
use App\Plugin\InvalidPluginException;
use App\Plugin\Manifest\PluginSetting;
use App\Plugin\Manifest\PluginSettingType;
use App\Repository\InstalledPluginRepository;
use App\Security\DataCipher;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Réglages des plugins (champ « settings » du manifeste), saisis dans Administration › Plugins.
 *
 * Utilisation par un plugin (service autowiré) :
 *   $token = $settings->get('imperium.tmdb', 'apiToken');   // valeur, ou défaut du manifeste, ou null
 *
 * Les réglages « secret » sont chiffrés en base (ICC_DATA_KEY) et ne sont jamais renvoyés au navigateur.
 */
final class PluginSettings implements PluginSettingsReader, ResetInterface
{
    /** @var array<string, array<string, PluginSettingValue>> */
    private array $values = [];

    public function __construct(
        private readonly InstalledPluginRepository $plugins,
        private readonly EntityManagerInterface $em,
        private readonly DataCipher $cipher,
        private readonly Translator $translator,
    ) {
    }

    /** Valeur d'un réglage (défaut du manifeste si non saisi) ; null si inconnu ou vide. */
    public function get(string $pluginId, string $code): string|int|bool|null
    {
        $definition = $this->definitions($pluginId)[$code] ?? null;
        if (null === $definition) {
            return null;
        }
        $stored = $this->stored($pluginId)[$code] ?? null;
        if (null === $stored) {
            return $definition->default;
        }
        if (PluginSettingType::Secret === $definition->type) {
            return $this->cipher->decrypt($stored->getValue(), self::context($pluginId, $code));
        }
        $value = json_decode($stored->getValue(), true);

        return \is_string($value) || \is_int($value) || \is_bool($value) ? $value : $definition->default;
    }

    /** Tous les réglages obligatoires ont-ils une valeur ? */
    public function isComplete(string $pluginId): bool
    {
        foreach ($this->definitions($pluginId) as $code => $definition) {
            if ($definition->required && null === $this->get($pluginId, $code)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Réglages pour l'administration : définition + valeur (secrets masqués : seulement « renseigné ou non »).
     *
     * @return list<array<string, mixed>>
     */
    public function describe(string $pluginId): array
    {
        $out = [];
        foreach ($this->definitions($pluginId) as $code => $definition) {
            $stored = $this->stored($pluginId)[$code] ?? null;
            $out[] = [
                ...$definition->toArray(),
                'value' => PluginSettingType::Secret === $definition->type ? null : $this->get($pluginId, $code),
                'isSet' => null !== $stored,
                'updatedAt' => $stored?->getUpdatedAt()->format(\DATE_ATOM),
            ];
        }

        return $out;
    }

    /**
     * Enregistre les valeurs fournies. Secret : chaîne vide ou absente = inchangé ; null explicite = effacé.
     *
     * @param array<string, mixed> $values
     */
    public function save(string $pluginId, array $values): void
    {
        $definitions = $this->definitions($pluginId);
        $unknown = array_diff(array_keys($values), array_keys($definitions));
        if ([] !== $unknown) {
            throw new InvalidPluginException('Réglage inconnu : {code}.', ['code' => mb_substr((string) reset($unknown), 0, 40)]);
        }
        $stored = $this->stored($pluginId);
        foreach ($definitions as $code => $definition) {
            if (!\array_key_exists($code, $values)) {
                continue;
            }
            $raw = $values[$code];
            if (PluginSettingType::Secret === $definition->type && '' === $raw) {
                continue; // champ laissé vide : secret inchangé
            }
            try {
                $value = $definition->normalize($raw);
            } catch (InvalidPluginException $e) {
                throw new InvalidPluginException('Réglage « {label} » : {error}', ['label' => $this->translator->trans($definition->label, [], $pluginId), 'error' => $this->translator->exception($e)]);
            }
            if (null === $value) {
                if (isset($stored[$code])) {
                    $this->em->remove($stored[$code]);
                }
                continue;
            }
            $encoded = PluginSettingType::Secret === $definition->type
                ? $this->cipher->encrypt((string) $value, self::context($pluginId, $code))
                : json_encode($value, \JSON_THROW_ON_ERROR);
            isset($stored[$code]) ? $stored[$code]->change($encoded) : $this->em->persist(new PluginSettingValue($pluginId, $code, $encoded));
        }
        foreach ($definitions as $code => $definition) {
            $present = \array_key_exists($code, $values) ? null !== $values[$code] && '' !== $values[$code] : isset($stored[$code]);
            if ($definition->required && !$present && !isset($stored[$code]) && null === $definition->default) {
                throw new InvalidPluginException('Réglage obligatoire : {label}.', ['label' => $this->translator->trans($definition->label, [], $pluginId)]);
            }
        }
        $this->em->flush();
        unset($this->values[$pluginId]);
    }

    /** Suppression à la désinstallation (secrets compris). */
    public function purge(string $pluginId): void
    {
        foreach ($this->em->getRepository(PluginSettingValue::class)->findBy(['pluginId' => $pluginId]) as $value) {
            $this->em->remove($value);
        }
        $this->em->flush();
        unset($this->values[$pluginId]);
    }

    public function hasSecrets(string $pluginId): bool
    {
        foreach ($this->definitions($pluginId) as $definition) {
            if (PluginSettingType::Secret === $definition->type) {
                return true;
            }
        }

        return false;
    }

    public function reset(): void
    {
        $this->values = [];
    }

    /** @return array<string, PluginSetting> */
    private function definitions(string $pluginId): array
    {
        $plugin = $this->plugins->findOneByPluginId($pluginId);
        $out = [];
        foreach (null !== $plugin ? $plugin->getSettingDefinitions() : [] as $definition) {
            $out[$definition->code] = $definition;
        }

        return $out;
    }

    /** @return array<string, PluginSettingValue> */
    private function stored(string $pluginId): array
    {
        if (!isset($this->values[$pluginId])) {
            $this->values[$pluginId] = [];
            foreach ($this->em->getRepository(PluginSettingValue::class)->findBy(['pluginId' => $pluginId]) as $value) {
                $this->values[$pluginId][$value->getCode()] = $value;
            }
        }

        return $this->values[$pluginId];
    }

    private static function context(string $pluginId, string $code): string
    {
        return 'plugin-setting:'.$pluginId.':'.$code;
    }
}
