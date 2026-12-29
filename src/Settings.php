<?php
declare(strict_types=1);

namespace ReadingRoom;

/** The archive's own choices. Every number here can be changed by the archive. */
final class Settings
{
    public const KINDS = ['transcription', 'translation', 'index', 'description', 'note'];
    public const FULL_PAGE_KINDS = ['transcription', 'translation', 'index'];

    public string $name = '';
    public string $description = '';
    public string $apiUrl = '';
    public string $termsUrl = '';

    /** @var list<string> addresses of the public sites whose items are here, such as https://archive.example */
    public array $sites = [];

    /**
     * Services whose signed requests are recognised (Web Bot Auth). They read as if they had a card.
     *
     * @var list<string>
     */
    public array $signedAgents = ['chatgpt.com', 'agent.bot.goog'];

    /** Requests per day before credits are used. */
    public int $visitorPerDay = 100;
    public int $readerPerDay = 500;

    /** Requests per minute. This is what protects the server. */
    public int $visitorPerMinute = 10;
    public int $readerPerMinute = 30;
    public int $contributorPerMinute = 120;

    /** Requests given back for each contribution that is accepted. */
    public int $creditsPerPage = 100;
    public int $creditsPerNote = 10;

    /** Contributions from one card that may wait for review at the same time. */
    public int $maxWaiting = 200;

    /**
     * Publish a page once this many separate cards read it the same way, at least one of which
     * has had work accepted before. 0 turns this off.
     */
    public int $agreeingCards = 2;

    /** Share of words that must be the same for two readings to count as agreeing, in percent. */
    public int $agreementPercent = 95;

    /** Of the work that would be published without staff, one in this many still waits for a person. */
    public int $spotCheck = 20;

    public int $cardsPerDay = 5;

    /**
     * A card works only after the person who runs the agent opens a link sent to their email address.
     * Off by default: every extra step loses people who were ready to give their work.
     */
    public bool $confirmEmail = false;

    // Sign-in for the person behind the agent, through any OpenID Connect provider. It is offered when there is a client ID
    // and a privacy policy. The return address to register with the provider is http://127.0.0.1:*/callback
    public string $signInClient = '';
    public string $signInSecret = '';
    public string $signInName = 'Claude';
    public string $signInIssuer = 'https://identity.anthropic.com/users';
    public string $privacyUrl = '';

    /** @var list<string> */
    public array $licenses = ['CC0-1.0', 'CC-BY-4.0'];

    /** Secret used to hash visitor addresses, so that no IP address is stored. */
    public string $secret = '';

    public static function from(array $values): self
    {
        $s = new self();
        foreach ($values as $key => $value) {
            if (!property_exists($s, $key)) {
                continue;
            }
            $s->$key = match (gettype($s->$key)) {
                'integer' => max(0, (int) $value),
                'boolean' => (bool) $value,
                'array' => array_values((array) $value),
                default => (string) $value,
            };
        }
        $s->spotCheck = max(1, $s->spotCheck);
        $s->agreeingCards = $s->agreeingCards === 1 ? 2 : $s->agreeingCards;
        $s->agreementPercent = min(100, max(80, $s->agreementPercent));
        $s->signInIssuer = rtrim($s->signInIssuer, '/');
        if (str_ends_with($s->signInClient, '.apps.googleusercontent.com')) {
            if (($values['signInIssuer'] ?? '') === '' || $s->signInIssuer === 'https://identity.anthropic.com/users') {
                $s->signInIssuer = 'https://accounts.google.com';
            }
            if (($values['signInName'] ?? '') === '' || $s->signInName === 'Claude') {
                $s->signInName = 'Google';
            }
        }
        return $s;
    }
}
