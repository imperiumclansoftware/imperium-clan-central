<?php

declare(strict_types=1);

namespace App\Mail;

use App\Entity\SmtpSettings;
use App\Security\DataCipher;
use App\Settings\SettingsStore;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/** Envoie les e-mails via le serveur SMTP configuré dans l'administration (relu à chaque envoi). */
final readonly class SmtpMailer
{
    public const string PASSWORD_CONTEXT = 'smtp.password';

    public function __construct(
        private SettingsStore $settings,
        private DataCipher $cipher,
    ) {
    }

    public function isConfigured(): bool
    {
        $smtp = $this->settings->smtp();

        return $smtp->isEnabled() && '' !== $smtp->getHost() && '' !== $smtp->getFromAddress();
    }

    /** @throws MailerException message lisible pour l'administrateur, sans secret */
    public function send(Email $email): void
    {
        $smtp = $this->settings->smtp();
        if (!$this->isConfigured()) {
            throw new MailerException('L’envoi d’e-mails n’est pas configuré ou est désactivé.');
        }

        $email->from(new Address($smtp->getFromAddress(), $smtp->getFromName()));
        try {
            $this->transport($smtp)->send($email);
        } catch (TransportExceptionInterface $e) {
            throw new MailerException('Le serveur SMTP a refusé l’envoi : {reason}', ['reason' => mb_substr($e->getMessage(), 0, 300)], $e);
        }
    }

    private function transport(SmtpSettings $smtp): EsmtpTransport
    {
        $transport = new EsmtpTransport($smtp->getHost(), $smtp->getPort(), 'ssl' === $smtp->getEncryption());
        if ('tls' === $smtp->getEncryption()) {
            $transport->setAutoTls(true);
            $transport->setRequireTls(true); // pas de repli silencieux en clair
        } elseif ('none' === $smtp->getEncryption()) {
            $transport->setAutoTls(false);
        }
        if ('' !== $smtp->getUsername()) {
            $transport->setUsername($smtp->getUsername());
            $encrypted = $smtp->getEncryptedPassword();
            $transport->setPassword(null === $encrypted ? '' : $this->cipher->decrypt($encrypted, self::PASSWORD_CONTEXT));
        }

        return $transport;
    }
}
