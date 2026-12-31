<?php

declare(strict_types=1);

namespace DarkMode;

/**
 * What was captured, persisted as one option. Immutable.
 */
final class State
{
    /** Style label of an automatic variant (SheetStore::generate()). */
    public const GENERATED = 'Automatic (generated from the main style)';

    public function __construct(
        public readonly Scheme $base,
        public readonly int $themeId,
        public readonly string $style,
        public readonly string $capturedAt,
        public readonly string $altHash,
        public readonly string $baseHashAtCapture,
        public readonly bool $hasRtl,
        /** Lightweight mode: serve the generated colour diff instead of the full alternate sheet. */
        public readonly bool $lightweight = false,
        /**
         * Which generator made a generated scheme: SheetStore::GENERATION at that time. 0 for a scheme stored by
         * 0.12.0 or older, which kept no such field, and for a captured style, which no generator made.
         */
        public readonly int $generation = 0,
    ) {}

    public function isGenerated(): bool
    {
        return $this->style === self::GENERATED;
    }

    /**
     * A generated scheme made by an older generator than this version's, whose hint nobody dismissed: the panel says
     * once that "Generate again" gives better colours. Never for a captured style, and never after a new "Generate".
     *
     * @param int $dismissed the newest generation whose hint was dismissed on this site (Platform::dismissedGeneration())
     */
    public function wantsNewGeneration(int $dismissed, int $current = SheetStore::GENERATION): bool
    {
        return $this->isGenerated() && $this->generation < $current && $dismissed < $current;
    }

    /** The scheme of the captured stylesheet. */
    public function alt(): Scheme
    {
        return $this->base->opposite();
    }

    /**
     * Short hash used as the cache-busting version of the alternate sheet URL. The diff depends on
     * the base it was built against too, so a rebuild changes the version.
     */
    public function version(): string
    {
        return substr($this->lightweight ? hash('sha256', $this->altHash . $this->baseHashAtCapture) : $this->altHash, 0, 8);
    }

    /**
     * The base sheet the alternate one is paired with is known. At capture time the base IS the
     * captured sheet, so baseHashAtCapture starts equal to altHash; it is set to the real base the
     * first time the admin screen sees the owner's main style again (see pairWith()).
     */
    public function isPaired(): bool
    {
        return !hash_equals($this->altHash, $this->baseHashAtCapture);
    }

    /** Records $currentBaseHash as the paired base, once the owner has switched back. */
    public function pairWith(string $currentBaseHash): ?self
    {
        if ($this->isPaired() || $this->isSameAsBase($currentBaseHash)) {
            return null;
        }

        return $this->with(baseHash: $currentBaseHash);
    }

    public function with(?string $baseHash = null, ?bool $lightweight = null): self
    {
        return new self(
            $this->base,
            $this->themeId,
            $this->style,
            $this->capturedAt,
            $this->altHash,
            $baseHash ?? $this->baseHashAtCapture,
            $this->hasRtl,
            $lightweight ?? $this->lightweight,
            $this->generation,
        );
    }

    /**
     * The owner captured the style and has not yet switched the customizer back to the base style:
     * both sheets are the same, so the toggle would change nothing.
     */
    public function isSameAsBase(string $currentBaseHash): bool
    {
        return hash_equals($this->altHash, $currentBaseHash);
    }

    /**
     * The base style was saved again after pairing. The site still works; shared non-colour edits
     * (fonts, spacing) will be missing from the alternate scheme until a re-capture, and a
     * lightweight diff still reflects the old base until it is rebuilt.
     */
    public function isStale(string $currentBaseHash): bool
    {
        return $this->isPaired()
            && !$this->isSameAsBase($currentBaseHash)
            && !hash_equals($this->baseHashAtCapture, $currentBaseHash);
    }

    /** @return array<string, string|int|bool> */
    public function toArray(): array
    {
        return [
            'base' => $this->base->value,
            'theme_id' => $this->themeId,
            'style' => $this->style,
            'captured_at' => $this->capturedAt,
            'alt_hash' => $this->altHash,
            'base_hash_at_capture' => $this->baseHashAtCapture,
            'has_rtl' => $this->hasRtl,
            'lightweight' => $this->lightweight,
            'generation' => $this->generation,
        ];
    }

    /**
     * Returns null for a missing or malformed option, so the plugin stays inert. A state stored by 0.12.0 or older has
     * no generation and loads as it is: generation 0, the one before SheetStore::GENERATION was counted.
     */
    public static function fromArray(mixed $data): ?self
    {
        if (!is_array($data)) {
            return null;
        }

        $altHash = $data['alt_hash'] ?? null;
        $baseHash = $data['base_hash_at_capture'] ?? null;
        $themeId = $data['theme_id'] ?? null;

        if (!is_string($altHash) || !preg_match('/^[0-9a-f]{64}$/', $altHash)
            || !is_string($baseHash) || !preg_match('/^[0-9a-f]{64}$/', $baseHash)
            || !is_int($themeId)) {
            return null;
        }

        return new self(
            Scheme::fromInput($data['base'] ?? null),
            $themeId,
            is_string($data['style'] ?? null) ? $data['style'] : '',
            is_string($data['captured_at'] ?? null) ? $data['captured_at'] : '',
            $altHash,
            $baseHash,
            ($data['has_rtl'] ?? false) === true,
            ($data['lightweight'] ?? false) === true,
            is_int($data['generation'] ?? null) ? $data['generation'] : 0,
        );
    }
}
