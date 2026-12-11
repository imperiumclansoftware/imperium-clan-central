<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Market d'où les plugins sont installés (une seule ligne) : adresse et clés publiques de signature approuvées par
 * un administrateur, après un test de connexion. ICC_MARKETPLACE_URL, si elle est définie, remplace l'adresse.
 */
#[ORM\Entity]
class MarketplaceSettings
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 255)]
    private string $url = '';

    /** @var array<string, string> keyId → clé publique Ed25519 (base64) */
    #[ORM\Column(type: Types::JSON)]
    private array $trustedKeys = [];

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->updatedAt = new \DateTimeImmutable();
    }

    /** @param array<string, string> $trustedKeys */
    public function update(string $url, array $trustedKeys): void
    {
        $this->url = $url;
        $this->trustedKeys = $trustedKeys;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    /** @return array<string, string> */
    public function getTrustedKeys(): array
    {
        return $this->trustedKeys;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
