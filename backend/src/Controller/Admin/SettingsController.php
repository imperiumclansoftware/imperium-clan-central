<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Access\CorePermissions;
use App\Controller\ApiErrors;
use App\Dto\Admin\EmailInput;
use App\Dto\Admin\SiteSettingsInput;
use App\Dto\Admin\SmtpSettingsInput;
use App\Entity\SmtpSettings;
use App\Mail\MailerException;
use App\Mail\SmtpMailer;
use App\Security\DataCipher;
use App\Settings\SettingsStore;
use App\Settings\Themes;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Configuration du site et du serveur SMTP. */
#[Route('/api/admin')]
final class SettingsController extends AbstractController
{
    use ApiErrors;

    public function __construct(
        private readonly SettingsStore $settings,
        private readonly EntityManagerInterface $em,
        private readonly DataCipher $cipher,
        private readonly SmtpMailer $mailer,
        #[Autowire(service: 'monolog.logger.security')] private readonly LoggerInterface $audit,
    ) {
    }

    #[Route('/settings', name: 'admin_settings_show', methods: ['GET'])]
    #[IsGranted(CorePermissions::SETTINGS)]
    public function site(): JsonResponse
    {
        $site = $this->settings->site();

        return $this->json([
            'siteName' => $site->getSiteName(),
            'defaultTheme' => $site->getDefaultTheme(),
            'availableThemes' => $site->getAvailableThemes(),
            'themes' => array_map(fn (string $name, string $label): array => ['name' => $name, 'label' => $this->trans($label)], array_keys(Themes::ALL), Themes::ALL),
        ]);
    }

    #[Route('/settings', name: 'admin_settings_update', methods: ['PUT'])]
    #[IsGranted(CorePermissions::SETTINGS)]
    public function updateSite(#[MapRequestPayload] SiteSettingsInput $input): JsonResponse
    {
        $this->settings->site()->update(trim($input->siteName), $input->defaultTheme, $input->availableThemes);
        $this->em->flush();

        return $this->site();
    }

    #[Route('/smtp', name: 'admin_smtp_show', methods: ['GET'])]
    #[IsGranted(CorePermissions::SMTP)]
    public function smtp(): JsonResponse
    {
        return $this->json($this->smtpOutput($this->settings->smtp()));
    }

    #[Route('/smtp', name: 'admin_smtp_update', methods: ['PUT'])]
    #[IsGranted(CorePermissions::SMTP)]
    public function updateSmtp(#[MapRequestPayload] SmtpSettingsInput $input): JsonResponse
    {
        if ($input->enabled && ('' === $input->host || '' === $input->fromAddress)) {
            return $this->error('Serveur et adresse d’expédition sont obligatoires pour activer l’envoi.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $smtp = $this->settings->smtp();
        if (null !== $input->password && '' !== $input->password && !$this->cipher->isConfigured()) {
            return $this->error('ICC_DATA_KEY n’est pas configurée : impossible de stocker le mot de passe chiffré.', Response::HTTP_CONFLICT);
        }

        $smtp->update($input->enabled, $input->host, $input->port, $input->encryption, $input->username, $input->fromAddress, trim($input->fromName));
        if (null !== $input->password) {
            $smtp->setEncryptedPassword('' === $input->password ? null : $this->cipher->encrypt($input->password, SmtpMailer::PASSWORD_CONTEXT));
        }
        $this->em->flush();
        $this->audit->info('Configuration SMTP modifiée.', ['user' => $this->getUser()?->getUserIdentifier()]);

        return $this->json($this->smtpOutput($smtp));
    }

    #[Route('/smtp/test', name: 'admin_smtp_test', methods: ['POST'])]
    #[IsGranted(CorePermissions::SMTP)]
    public function testSmtp(#[MapRequestPayload] EmailInput $input): JsonResponse
    {
        try {
            $this->mailer->send((new Email())
                ->to($input->to)
                ->subject('Test d’envoi — '.$this->settings->site()->getSiteName())
                ->text('Cet e-mail confirme que le serveur SMTP est correctement configuré.'));
        } catch (MailerException $e) {
            return $this->error($e, Response::HTTP_BAD_GATEWAY);
        }

        return $this->json(['sent' => true]);
    }

    /** @return array<string, mixed> le mot de passe n'est jamais renvoyé, seulement sa présence */
    private function smtpOutput(SmtpSettings $smtp): array
    {
        return [
            'enabled' => $smtp->isEnabled(),
            'host' => $smtp->getHost(),
            'port' => $smtp->getPort(),
            'encryption' => $smtp->getEncryption(),
            'username' => $smtp->getUsername(),
            'hasPassword' => null !== $smtp->getEncryptedPassword(),
            'fromAddress' => $smtp->getFromAddress(),
            'fromName' => $smtp->getFromName(),
            'encryptionKeyConfigured' => $this->cipher->isConfigured(),
        ];
    }
}
