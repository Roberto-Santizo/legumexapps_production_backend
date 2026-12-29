<?php

namespace App\Mail\Transport;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Override;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\MessageConverter;
use Symfony\Component\Mime\Part\DataPart;
use Throwable;

class MicrosoftGraphTransport extends AbstractTransport
{
    private const TIMEOUT_SECONDS = 15;

    private const CONNECT_TIMEOUT_SECONDS = 5;

    private const MAX_ATTEMPTS = 3;

    /**
     * cURL messages of failures that happen before the request is sent, so retrying cannot duplicate an email.
     */
    private const CONNECT_FAILURES = [
        'Could not resolve host',
        'Resolving timed out',
        'Failed to connect',
        'Connection timed out',
    ];

    /**
     * Seconds subtracted from the token lifetime so it is never used right before it expires.
     */
    private const TOKEN_EXPIRATION_MARGIN = 300;

    public function __construct(
        private readonly ?string $tenantId,
        private readonly ?string $clientId,
        private readonly ?string $clientSecret,
    ) {
        parent::__construct();
    }

    /**
     * Send the message from the mailbox of its sender, which must exist in the tenant.
     */
    #[Override]
    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $envelope = $message->getEnvelope();
        $sender = rawurlencode($envelope->getSender()->getAddress());

        try {
            $response = $this->request()
                ->withToken($this->accessToken())
                ->post("https://graph.microsoft.com/v1.0/users/{$sender}/sendMail", [
                    'message' => $this->message($email, $envelope),
                    'saveToSentItems' => false,
                ]);
        } catch (ConnectionException $exception) {
            throw new TransportException("No se pudo conectar con Microsoft Graph: {$exception->getMessage()}", 0, $exception);
        }

        if ($response->successful()) {
            return;
        }

        if (in_array($response->status(), [401, 403], true)) {
            Cache::forget($this->tokenCacheKey());
        }

        throw $this->failure('Microsoft Graph sendMail', $response, $response->json('error.message'));
    }

    /**
     * Build the Graph representation of the email.
     *
     * @return array<string, mixed>
     */
    private function message(Email $email, Envelope $envelope): array
    {
        $html = $email->getHtmlBody();

        return [
            'subject' => (string) $email->getSubject(),
            'body' => [
                'contentType' => $html !== null ? 'HTML' : 'Text',
                'content' => (string) ($html ?? $email->getTextBody()),
            ],
            'from' => $this->recipient($email->getFrom()[0] ?? $envelope->getSender()),
            'toRecipients' => $this->recipients($this->toAddresses($email, $envelope)),
            'ccRecipients' => $this->recipients($email->getCc()),
            'bccRecipients' => $this->recipients($email->getBcc()),
            'replyTo' => $this->recipients($email->getReplyTo()),
            'attachments' => array_map($this->attachment(...), $email->getAttachments()),
        ];
    }

    /**
     * Envelope recipients without the CC and BCC ones.
     *
     * @return array<int, Address>
     */
    private function toAddresses(Email $email, Envelope $envelope): array
    {
        $copied = array_map(
            fn (Address $address): string => $address->getAddress(),
            [...$email->getCc(), ...$email->getBcc()],
        );

        return array_filter(
            $envelope->getRecipients(),
            fn (Address $address): bool => ! in_array($address->getAddress(), $copied, true),
        );
    }

    /**
     * @param  array<int, Address>  $addresses
     * @return list<array{emailAddress: array{address: string, name?: string}}>
     */
    private function recipients(array $addresses): array
    {
        return array_map($this->recipient(...), array_values($addresses));
    }

    /**
     * @return array{emailAddress: array{address: string, name?: string}}
     */
    private function recipient(Address $address): array
    {
        return ['emailAddress' => array_filter([
            'address' => $address->getAddress(),
            'name' => $address->getName(),
        ])];
    }

    /**
     * @return array<string, mixed>
     */
    private function attachment(DataPart $attachment): array
    {
        $isInline = $attachment->getDisposition() === 'inline';
        $name = $attachment->getFilename() ?? 'adjunto';

        return [
            '@odata.type' => '#microsoft.graph.fileAttachment',
            'name' => $name,
            'contentType' => $attachment->getContentType(),
            'contentBytes' => base64_encode($attachment->getBody()),
            'isInline' => $isInline,
            ...($isInline ? ['contentId' => $attachment->hasContentId() ? $attachment->getContentId() : $name] : []),
        ];
    }

    /**
     * App-only access token, cached encrypted until shortly before it expires.
     */
    private function accessToken(): string
    {
        $cached = Cache::get($this->tokenCacheKey());

        if (is_string($cached)) {
            return Crypt::decryptString($cached);
        }

        $response = $this->request()->asForm()->post(
            "https://login.microsoftonline.com/{$this->tenantId}/oauth2/v2.0/token",
            [
                'grant_type' => 'client_credentials',
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
                'scope' => 'https://graph.microsoft.com/.default',
            ],
        );

        $token = $response->json('access_token');

        if (! $response->successful() || ! is_string($token)) {
            throw $this->failure('La autenticación con Microsoft Graph', $response, $response->json('error_description'));
        }

        Cache::put(
            $this->tokenCacheKey(),
            Crypt::encryptString($token),
            max(0, (int) $response->json('expires_in') - self::TOKEN_EXPIRATION_MARGIN),
        );

        return $token;
    }

    private function tokenCacheKey(): string
    {
        return "microsoft-graph-mail-token:{$this->tenantId}:{$this->clientId}";
    }

    /**
     * Request that only retries when the connection could not be established.
     */
    private function request(): PendingRequest
    {
        return Http::timeout(self::TIMEOUT_SECONDS)
            ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
            ->retry(
                self::MAX_ATTEMPTS,
                fn (int $attempt): int => $attempt * 1000,
                fn (Throwable $exception): bool => $exception instanceof ConnectionException
                    && Str::contains($exception->getMessage(), self::CONNECT_FAILURES),
                throw: false,
            );
    }

    private function failure(string $operation, Response $response, mixed $description): TransportException
    {
        $description = is_string($description) ? $description : 'sin descripción';

        return new TransportException("{$operation} falló (status {$response->status()}): {$description}");
    }

    #[Override]
    public function __toString(): string
    {
        return 'microsoft-graph';
    }
}
