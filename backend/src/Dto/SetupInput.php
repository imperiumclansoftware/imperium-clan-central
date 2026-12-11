<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Formulaire de création du premier administrateur (installation). */
final readonly class SetupInput
{
    /** @param array<string, string> $marketplaceKeys */
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 64)]
        public string $code = '',
        #[Assert\NotBlank]
        #[Assert\Email]
        #[Assert\Length(max: 180)]
        public string $email = '',
        #[Assert\Length(max: 80)]
        public string $displayName = '',
        #[Assert\NotBlank]
        #[Assert\Length(min: 12, max: 4096)]
        #[Assert\PasswordStrength]
        #[Assert\NotCompromisedPassword(skipOnError: true)]
        public string $password = '',
        /** Market d'où installer les plugins (facultatif : configurable ensuite dans Administration → Plugins). */
        #[Assert\Length(max: 255)]
        public string $marketplaceUrl = '',
        /** Clés de signature approuvées après le test de connexion : keyId → clé publique. */
        #[Assert\Count(max: 10)]
        #[Assert\All([new Assert\Type('string'), new Assert\Length(max: 100)])]
        public array $marketplaceKeys = [],
    ) {
    }
}
