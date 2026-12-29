<?php
declare(strict_types=1);

namespace ReadingRoom;

/**
 * Published WordPress posts as archive items, with the images, PDFs and recordings that belong to them.
 * A file id is "<post>-<attachment>". The archive's own text of a scan is the Description field of its media item.
 * The ALTO or PAGE file of register-14.jpg is register-14.xml, in the same folder.
 */
final class WpCatalog implements Catalog, HasLayouts
{
    /** @param list<string> $types post types that hold archive items */
    public function __construct(private readonly \wpdb $wpdb, private readonly array $types)
    {
    }

    public function items(?string $after, int $limit, string $search, string $updatedSince): array
    {
        if ($this->types === []) {
            return ['items' => [], 'next' => null];
        }
        $where = "ID > %d AND post_status = 'publish' AND post_password = '' AND post_type IN (" . implode(', ', array_fill(0, count($this->types), '%s')) . ')';
        $args = [(int) $after, ...$this->types];
        if ($updatedSince !== '') {
            $where .= ' AND post_modified_gmt >= %s';
            $args[] = str_replace(['T', 'Z'], [' ', ''], $updatedSince);
        }
        foreach (Text::terms($search) as $word) {
            $where .= " AND (post_title LIKE %s OR post_content LIKE %s OR ID IN (SELECT post_parent FROM {$this->wpdb->posts} WHERE post_type = 'attachment' AND post_content LIKE %s))";
            array_push($args, "%$word%", "%$word%", "%$word%");
        }
        $args[] = $limit + 1;
        $ids = array_map('intval', $this->wpdb->get_col($this->wpdb->prepare("SELECT ID FROM {$this->wpdb->posts} WHERE $where ORDER BY ID LIMIT %d", $args)));
        $more = count($ids) > $limit;
        $ids = array_slice($ids, 0, $limit);
        _prime_post_caches($ids);
        $items = array_values(array_filter(array_map(fn (int $id): ?array => $this->item((string) $id), $ids)));
        return ['items' => $items, 'next' => $more ? (string) end($ids) : null];
    }

    public function item(string $id): ?array
    {
        $post = ctype_digit($id) ? get_post((int) $id) : null;
        if (!$post instanceof \WP_Post || $post->post_status !== 'publish' || $post->post_password !== '' || !in_array($post->post_type, $this->types, true)) {
            return null;
        }
        return [
            'id' => (string) $post->ID,
            'title' => html_entity_decode(wp_strip_all_tags(get_the_title($post)), ENT_QUOTES, 'UTF-8'),
            'url' => (string) get_permalink($post),
            'description' => wp_html_excerpt(html_entity_decode(strip_shortcodes(excerpt_remove_blocks($post->post_excerpt !== '' ? $post->post_excerpt : $post->post_content)), ENT_QUOTES, 'UTF-8'), 2000),
            /** The date of the document itself, as the archive writes it. WordPress has no field for it, so a site can supply one. */
            'date' => (string) apply_filters('agent_reading_room_item_date', '', $post),
            'updated' => (string) get_post_modified_time('Y-m-d\TH:i:s\Z', true, $post),
            'files' => array_values(array_filter(array_map(fn (int $file): ?array => $this->file($post->ID, $file), $this->fileIds($post)))),
        ];
    }

    public function findByUrl(string $url): ?array
    {
        $id = url_to_postid($url) ?: $this->bySlug($url);
        if ($id === 0) {
            $scan = attachment_url_to_postid($url);
            $id = $scan > 0 ? (int) wp_get_post_parent_id($scan) : 0;
        }
        return $id > 0 ? $this->item((string) $id) : null;
    }

    /** Finds a post by the last part of its address, for sites whose links WordPress cannot resolve by itself. */
    private function bySlug(string $url): int
    {
        $core = static fn (string $u): string => rtrim(preg_replace(['~^https?://(www\.)?~i', '~[?#].*$~'], '', $u), '/');
        $slug = sanitize_title(rawurldecode(basename((string) parse_url($url, PHP_URL_PATH))));
        if ($slug === '' || $this->types === []) {
            return 0;
        }
        foreach (get_posts(['name' => $slug, 'post_type' => $this->types, 'post_status' => 'publish', 'numberposts' => 5]) as $post) {
            if ($core((string) get_permalink($post)) === $core($url)) {
                return $post->ID;
            }
        }
        return 0;
    }

    public function locate(string $fileId): ?array
    {
        if (preg_match('/^(\d+)-(\d+)$/', $fileId, $m) !== 1) {
            return null;
        }
        $item = $this->item($m[1]);
        if ($item === null || !in_array($fileId, array_column($item['files'], 'id'), true)) {
            return null;
        }
        $id = (int) $m[2];
        $path = self::path($id);
        if (!is_file($path)) {
            return ['redirect' => (string) wp_get_attachment_url($id)];
        }
        return ['path' => $path, 'mime' => wp_check_filetype($path)['type'] ?: (string) get_post_mime_type($id)];
    }

    public function layout(string $fileId): ?string
    {
        if ($this->locate($fileId) === null) {
            return null;
        }
        $path = self::layoutPath(get_post((int) substr($fileId, strpos($fileId, '-') + 1)));
        return $path === '' ? null : ((string) file_get_contents($path) ?: null);
    }

    /** The scan as it was uploaded: WordPress makes a smaller copy of a large image. */
    private static function path(int $id): string
    {
        return (string) (wp_attachment_is_image($id) ? wp_get_original_image_path($id) : get_attached_file($id));
    }

    private static function layoutPath(\WP_Post $media): string
    {
        $path = preg_replace('/\.[^.\/]+$/', '', self::path($media->ID)) . '.xml';
        /** Lets a site keep the ALTO or PAGE files of its scans in another place. */
        $path = (string) apply_filters('agent_reading_room_file_layout', $path, $media);
        return is_file($path) ? $path : '';
    }

    /** @return list<int> media items attached to a post, chosen as its image, or placed in its text */
    private function fileIds(\WP_Post $post): array
    {
        $ids = array_keys(get_attached_media('', $post));
        $ids[] = (int) get_post_thumbnail_id($post);
        preg_match_all('/wp-image-(\d+)|"ids?":\[?([\d,]+)|\bids="([\d,\s]+)"/', $post->post_content, $found);
        foreach (array_merge($found[1], $found[2], $found[3]) as $list) {
            array_push($ids, ...array_map('intval', explode(',', $list)));
        }
        /** Lets a site add or remove files, for example when a theme keeps scans in its own fields. */
        $ids = (array) apply_filters('agent_reading_room_item_files', $ids, $post);
        return array_values(array_unique(array_filter(array_map('intval', $ids))));
    }

    private function file(int $postId, int $id): ?array
    {
        $media = get_post($id);
        $mime = $media instanceof \WP_Post && $media->post_type === 'attachment' ? (string) $media->post_mime_type : '';
        if ($mime === 'image/svg+xml' || preg_match('~^(image|audio)/|^application/pdf$~', $mime) !== 1) {
            return null;
        }
        // A scan that was uploaded to a page that is not public stays private.
        if ($media->post_parent > 0 && $media->post_parent !== $postId) {
            $parent = get_post($media->post_parent);
            if ($parent instanceof \WP_Post && ($parent->post_status !== 'publish' || $parent->post_password !== '')) {
                return null;
            }
        }
        return [
            'id' => "$postId-$id",
            'title' => html_entity_decode(wp_strip_all_tags($media->post_title), ENT_QUOTES, 'UTF-8'),
            'mime' => $mime,
            'url' => (string) wp_get_attachment_url($id),
            'text' => trim(wp_strip_all_tags((string) apply_filters('agent_reading_room_file_text', $media->post_content, $media))),
        ] + (self::layoutPath($media) !== '' ? ['layout' => true] : []);
    }
}
