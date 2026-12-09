<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use App\Entity\SmtpSettings;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class SmtpSettingsInput
{
    public function __construct(
        public bool $enabled = false,
        #[Assert\Length(max: 255)]
        #[Assert\Regex('/^[A-Za-z0-9.-]*$/', message: 'Nom d’hôte invalide.')]
        public string $host = '',
        #[Assert\Range(min: 1, max: 65535)]
        public int $port = 587,
        #[Assert\Choice(choices: SmtpSettings::ENCRYPTIONS)]
        public string $encryption = 'tls',
        #[Assert\Length(max: 255)]
        public string $username = '',
        /** null = conserver le mot de passe enregistré ; "" = l'effacer */
        #[Assert\Length(max: 255)]
        public ?string $password = null,
        #[Assert\Email]
        #[Assert\Length(max: 180)]
        public string $fromAddress = '',
        #[Assert\Length(max: 80)]
        #[Assert\Regex('/^[^\r\n]*$/')]
        public string $fromName = '',
    ) {
    }
}
