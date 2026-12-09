<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Serveur d'envoi d'e-mails (une seule ligne). Le mot de passe est chiffré (XChaCha20-Poly1305,
 * App\Security\DataCipher) et n'est jamais renvoyé à l'interface.
 */
#[ORM\Entity]
class SmtpSettings
{
    public const array ENCRYPTIONS = ['tls', 'ssl', 'none'];

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column]
    private bool $enabled = false;

    #[ORM\Column(length: 255)]
    private string $host = '';

    #[ORM\Column]
    private int $port = 587;

    /** tls = STARTTLS (587), ssl = TLS implicite (465), none = sans chiffrement (déconseillé) */
    #[ORM\Column(length: 8)]
    private string $encryption = 'tls';

    #[ORM\Column(length: 255)]
    private string $username = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $encryptedPassword = null;

    #[ORM\Column(length: 180)]
    private string $fromAddress = '';

    #[ORM\Column(length: 80)]
    private string $fromName = '';

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function update(bool $enabled, string $host, int $port, string $encryption, string $username, string $fromAddress, string $fromName): void
    {
        \assert(\in_array($encryption, self::ENCRYPTIONS, true));
        $this->enabled = $enabled;
        $this->host = $host;
        $this->port = $port;
        $this->encryption = $encryption;
        $this->username = $username;
        $this->fromAddress = $fromAddress;
        $this->fromName = $fromName;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function setEncryptedPassword(?string $encryptedPassword): void
    {
        $this->encryptedPassword = $encryptedPassword;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function getHost(): string
    {
        return $this->host;
    }

    public function getPort(): int
    {
        return $this->port;
    }

    public function getEncryption(): string
    {
        return $this->encryption;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function getEncryptedPassword(): ?string
    {
        return $this->encryptedPassword;
    }

    public function getFromAddress(): string
    {
        return $this->fromAddress;
    }

    public function getFromName(): string
    {
        return $this->fromName;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
