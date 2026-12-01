<?php

namespace GoldenCorpus;

/** Every BirthPlace record the fixture import produced. */
final class DatasetSection implements Section
{
    public function __construct(private readonly FixtureDataset $dataset)
    {
    }

    public function name(): string
    {
        return 'dataset';
    }

    public function cases(): array
    {
        return array_map(Records::birthPlace(...), $this->dataset->records());
    }
}
