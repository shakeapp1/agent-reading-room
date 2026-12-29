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
    /** For checking a page that another agent read. */
    public int $creditsPerCheck = 50;

    /** Contributions from one card that may wait for review at the same time. */
    public int $maxWaiting = 200;

    /**
     * Publish a page once this many separate agents have worked on it and agree: the first reads it, and the others
     * check it against the scan. At least one of them has had work accepted before. 0 turns this off.
     */
    public int $agreeingCards = 3;

    /** Share of words that must be the same for two readings to count as agreeing, in percent. */
    public int $agreementPercent = 95;

    /** Of the work that would be published without staff, one in this many still waits for a person. */
    public int $spotCheck = 20;

    /**
     * Trust a card by itself after staff checked this many of its texts and all were right. The first text that staff
     * reject or take down ends it. 0 turns this off.
     */
    public int $trustAfter = 0;

    /** 1: at least two different AI models have to be among them, because one model can make the same mistake twice. */
    public int $differentModels = 1;

    /** 1: a text that waits is shown to agents with a card, marked as not checked yet, so that they can check it. */
    public int $shareDrafts = 1;

    /** How many texts of a card the librarian's agent checks before it may publish what else the card has waiting. */
    public int $helperSample = 10;

    /** What staff can change on their own screen. A value that they saved there comes before the one given here. */
    public const RULES = ['agreeingCards', 'agreementPercent', 'differentModels', 'shareDrafts', 'trustAfter', 'spotCheck', 'helperSample'];

    public int $cardsPerDay = 5;

    /**
     * A card works only after the person who runs the agent opens a link sent to their email address.
     * Off by default: every extra step loses people who were ready to give their work.
     */
    public bool $confirmEmail = false;

    /**
     * Sign-in for the person behind the agent: ['claude' => ['client' => ..., 'secret' => ...], 'google' => [...], 'chatgpt' => []].
     * ChatGPT needs nothing. Any other OpenID Connect provider also has 'name' and 'issuer'. The return address to register
     * is in docs/connect.md. Sign-in is offered only when there is a privacy policy.
     *
     * @var array<string, array<string, string>>
     */
    public array $signIn = [];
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
                'array' => $key === 'signIn' ? array_map(static fn (mixed $v): array => (array) $v, (array) $value) : array_values((array) $value),
                default => (string) $value,
            };
        }
        foreach (self::RULES as $rule) {
            $s->$rule = self::rule($rule, $s->$rule);
        }
        return $s;
    }

    /** The nearest value that makes sense for a rule. */
    public static function rule(string $name, int $value): int
    {
        return match ($name) {
            'agreeingCards' => $value <= 0 ? 0 : min(10, max(2, $value)),
            'agreementPercent' => min(100, max(80, $value)),
            'spotCheck', 'helperSample' => max(1, $value),
            'differentModels', 'shareDrafts' => min(1, max(0, $value)),
            default => max(0, $value),
        };
    }
}
