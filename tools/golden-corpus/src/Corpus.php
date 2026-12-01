<?php

namespace GoldenCorpus;

/** Assembles header + sections and serializes them to deterministic JSON. */
final class Corpus
{
    public const FORMAT_VERSION = 1;

    /**
     * @param  'structural'|'domain'  $name  which corpus file this is
     * @param  list<Section>  $sections
     * @param  array<string, string>  $errorIdentifiers  every error name a section emits => what raises it
     * @param  array<string, mixed>  $headerExtras  further header fields, after the common ones
     */
    public function __construct(
        private readonly Provenance $provenance,
        private readonly string $name,
        private readonly array $sections,
        private readonly array $errorIdentifiers,
        private readonly array $headerExtras = [],
    ) {
    }

    public function toJson(): string
    {
        $sections = [];
        foreach ($this->sections as $section) {
            $sections[$section->name()] = $section->cases();
        }

        $document = [
            'header' => $this->header(),
            'sections' => $sections,
        ];

        return json_encode(
            $document,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION
        )."\n";
    }

    /** @return array<string, mixed> */
    private function header(): array
    {
        return [
            'corpus_format_version' => self::FORMAT_VERSION,
            'corpus' => $this->name,
            'package' => 'robertogallea/laravel-codicefiscale',
            'package_version' => $this->provenance->packageVersion(),
            'git_commit' => $this->provenance->commit(),
            'working_tree_dirty' => $this->provenance->dirty(),
            // Errors are emitted as the exception's short class name.
            // Every name used by a section must be listed here.
            'error_identifiers' => $this->errorIdentifiers,
            ...$this->headerExtras,
        ];
    }
}
