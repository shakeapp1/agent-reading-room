<?php
declare(strict_types=1);

namespace ReadingRoom;

/**
 * What the archive holds. Write one of these to connect a different collection system.
 *
 * An item is ['id','title','url','description','date','updated','files' => [file, ...]].
 * A file is ['id','title','mime','url','text'], where 'text' is the archive's own current
 * transcription or OCR ('' when there is none). Return public material only.
 * A catalogue that also has ALTO or PAGE files implements HasLayouts.
 */
interface Catalog
{
    /**
     * Items in a fixed order, starting after the given cursor. The search covers titles,
     * descriptions and the archive's own texts.
     *
     * @return array{items: list<array>, next: ?string}
     */
    public function items(?string $after, int $limit, string $search, string $updatedSince): array;

    public function item(string $id): ?array;

    /** The item that lives at a public page address, so past work can be matched by link. */
    public function findByUrl(string $url): ?array;

    /**
     * Where to read a file from: ['path' => local file, 'mime' => type] or ['redirect' => URL].
     */
    public function locate(string $fileId): ?array;
}
