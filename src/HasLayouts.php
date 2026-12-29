<?php
declare(strict_types=1);

namespace ReadingRoom;

/**
 * For a catalogue that also knows where each line is on the page. Agents then correct the archive's text line by line,
 * and the archive gets its own file back with other words in the same places.
 *
 * A file that has such a layout also has 'layout' => true in what Catalog returns.
 */
interface HasLayouts
{
    /** The ALTO or PAGE XML file of a scan, as it is, or null. Return public material only. */
    public function layout(string $fileId): ?string;
}
