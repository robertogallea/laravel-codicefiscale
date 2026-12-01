<?php

namespace GoldenCorpus;

/** Where the corpus came from: package version and git commit. */
final class Provenance
{
    public function __construct(private readonly string $repositoryRoot)
    {
    }

    /** Nearest release tag reachable from HEAD. */
    public function packageVersion(): string
    {
        return $this->git('describe --tags --abbrev=0');
    }

    public function commit(): string
    {
        return $this->git('rev-parse HEAD');
    }

    /** True when tracked files differ from the commit (untracked files are ignored). */
    public function dirty(): bool
    {
        return $this->git('status --porcelain --untracked-files=no') !== '';
    }

    private function git(string $arguments): string
    {
        $output = [];
        exec('git -C '.escapeshellarg($this->repositoryRoot).' '.$arguments.' 2>&1', $output, $exitCode);

        if ($exitCode !== 0) {
            throw new \RuntimeException("git {$arguments} failed: ".implode("\n", $output));
        }

        return trim(implode("\n", $output));
    }
}
