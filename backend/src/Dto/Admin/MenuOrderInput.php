<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use Symfony\Component\Validator\Constraints as Assert;

/** Ordre complet des entrées, par position (déplacer une entrée = la mettre dans une autre liste). */
final readonly class MenuOrderInput
{
    /**
     * @param list<string> $header
     * @param list<string> $left
     * @param list<string> $right
     * @param list<string> $footer
     */
    public function __construct(
        #[Assert\All([new Assert\Uuid()])] #[Assert\Count(max: 100)]
        public array $header = [],
        #[Assert\All([new Assert\Uuid()])] #[Assert\Count(max: 100)]
        public array $left = [],
        #[Assert\All([new Assert\Uuid()])] #[Assert\Count(max: 100)]
        public array $right = [],
        #[Assert\All([new Assert\Uuid()])] #[Assert\Count(max: 100)]
        public array $footer = [],
    ) {
    }
}
