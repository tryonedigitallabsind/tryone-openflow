<?php

namespace App\Support;

use App\Engine\NodeException;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Email;

class MailSender
{
    public function send(array $smtp, array $to, string $subject, string $body): void
    {
        $host = strtolower((string) ($smtp['host'] ?? ''));
        $port = (int) ($smtp['port'] ?? 587);
        if (! in_array($port, [25, 465, 587, 2525], true)) {
            throw new NodeException('SMTP port must be 25, 465, 587 or 2525.', false);
        }
        [, , $ip] = SafeHttp::check('https://'.(str_contains($host, ':') ? "[{$host}]" : $host).'/');
        try {
            // Connect to the checked address, but verify the certificate against the host name.
            $transport = new EsmtpTransport(str_contains($ip, ':') ? "[{$ip}]" : $ip, $port, $port === 465);
            $transport->getStream()->setTimeout(20)->setStreamOptions(['ssl' => ['peer_name' => $host]]);
            if (! empty($smtp['username'])) {
                $transport->setUsername($smtp['username']);
                $transport->setPassword($smtp['password'] ?? '');
            }
            $message = (new Email)->from($smtp['from'] ?? '')->to(...$to)->subject($subject)->text($body);
            (new Mailer($transport))->send($message);
        } catch (\Throwable) {
            throw new NodeException('The mail server refused the message or could not be reached.');
        }
    }
}
