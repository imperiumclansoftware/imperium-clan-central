<?php

declare(strict_types=1);

namespace App\Setup;

use App\Entity\Role;
use App\Entity\User;
use App\Repository\RoleRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Premier administrateur créé depuis l'interface (installation sans secret ni identifiant pré-configuré) :
 * possible seulement tant qu'aucun compte n'existe, sous verrou (deux formulaires envoyés en même temps ne créent
 * qu'un compte), avec le code d'installation affiché dans les journaux du conteneur.
 */
final readonly class FirstAdmin
{
    public function __construct(
        private EntityManagerInterface $em,
        private RoleRepository $roles,
        private UserPasswordHasherInterface $hasher,
        private SetupCode $code,
        private LockFactory $locks,
    ) {
    }

    public function isPending(): bool
    {
        return 0 === $this->em->getRepository(User::class)->count([]);
    }

    /**
     * @throws SetupException message source (français) pour l'interface
     */
    public function create(string $code, string $email, string $displayName, string $password): User
    {
        $lock = $this->locks->createLock('app.first_admin', 30);
        if (!$lock->acquire()) {
            throw new SetupException('Installation en cours : réessayez dans un instant.');
        }
        try {
            if (!$this->isPending()) {
                throw new SetupException('L’installation est déjà terminée : connectez-vous.');
            }
            if (!$this->code->verify($code)) {
                throw new SetupException('Code d’installation incorrect : relisez-le dans les journaux du conteneur.');
            }
            $role = $this->roles->findOneByCode(Role::ADMIN) ?? throw new SetupException('Rôles absents : la préparation de la base n’est pas terminée.');

            $user = new User(mb_strtolower(trim($email)));
            $user->setDisplayName(trim($displayName));
            $user->setPassword($this->hasher->hashPassword($user, $password));
            $user->addAccessRole($role);
            $this->em->persist($user);
            $this->em->flush();
            $this->code->clear();

            return $user;
        } finally {
            $lock->release();
        }
    }
}
