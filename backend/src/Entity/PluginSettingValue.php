<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Valeur d'un réglage de plugin. JSON pour les valeurs simples ; chiffrée (DataCipher) pour un réglage « secret ».
 * Supprimée à la désinstallation du plugin.
 */
#[ORM\Entity]
#[ORM\Table(name: 'plugin_setting')]
#[ORM\UniqueConstraint(name: 'plugin_setting_key', columns: ['plugin_id', 'code'])]
class PluginSettingValue
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(type: Types::TEXT)]
    private string $value;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        #[ORM\Column(length: 64)] private string $pluginId,
        #[ORM\Column(length: 40)] private string $code,
        string $value,
    ) {
        $this->id = Uuid::v7();
        $this->change($value);
    }

    public function change(string $value): void
    {
        $this->value = $value;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getPluginId(): string
    {
        return $this->pluginId;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getValue(): string
    {
        return $this->value;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
