<?php

declare(strict_types=1);

namespace App\Identity\Service;

use App\Identity\Entity\User;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Exception\ExceptionInterface as MessengerException;
use Symfony\Component\Mime\Exception\RfcComplianceException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class UserMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private UrlGeneratorInterface $urlGenerator,
        #[Autowire('%env(MAILER_FROM)%')]
        private string $sender,
        #[Autowire('%env(DEFAULT_URI)%')]
        private string $baseUri,
    ) {
    }

    public function sendFirstLoginCode(User $user, string $code): bool
    {
        try {
            $email = new TemplatedEmail()
                ->from($this->sender)
                ->to($user->getEmail())
                ->subject('Первый вход в систему смен')
                ->htmlTemplate('identity/email/first_login.html.twig')
                ->context([
                    'firstName' => $user->getFirstName(),
                    'code' => $code,
                    'loginUrl' => rtrim($this->baseUri, '/') . $this->urlGenerator->generate('first_login'),
                ]);

            $this->mailer->send($email);
        } catch (MessengerException | RfcComplianceException) {
            return false;
        }

        return true;
    }
}
