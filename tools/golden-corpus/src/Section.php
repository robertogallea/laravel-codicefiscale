<?php

namespace GoldenCorpus;

/**
 * One named block of cases in the corpus. Adding a section means
 * implementing this and registering it in export.php.
 */
interface Section
{
    /** Key under "sections" in the output. */
    public function name(): string;

    /**
     * Plain-data cases: lists/maps of strings, ints, bools and nulls
     * only, so json_encode output is the whole serialization story.
     *
     * @return list<array<string, mixed>>
     */
    public function cases(): array;
}
