<?php
/** The public site of the made-up archive: one item, or what a search found. What the plugin adds comes through the_content. */

namespace ReadingRoom\Demo;

defined('ABSPATH') || exit;
?>
<!DOCTYPE html>
<html lang="<?= language() ?>" dir="<?= WORDS[language()]['dir'] ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
<style>
* { box-sizing: border-box; }
body { margin: 0; color: #1b2420; background: #fff; font: 1.0625rem/1.65 system-ui, sans-serif; }
.site { display: flex; flex-wrap: wrap; gap: .75rem 2rem; align-items: center; justify-content: space-between; padding: 1.25rem clamp(1.25rem, 4vw, 3rem); border-block-end: 1px solid #d5dcd8; }
.site p { margin: 0; font-weight: 600; }
.site form { display: flex; gap: .5rem; }
.site input, .site button { font: inherit; padding: .4rem .8rem; border: 1px solid #66756e; border-radius: 4px; background: #fff; color: inherit; }
.site button { cursor: pointer; }
main { max-inline-size: 80rem; margin-inline: auto; padding: 2rem clamp(1.25rem, 4vw, 3rem) 8rem; }
h1 { margin: 0 0 1.5rem; font-size: 1.9rem; line-height: 1.25; }
h2, h3 { margin: 0 0 .75rem; font-size: 1.2rem; }
main a { color: #0f4a3c; }
.item { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); gap: 1.5rem 3rem; align-items: start; }
.item figure { margin: 0; }
.item img, .found img { display: block; inline-size: 100%; block-size: auto; }
.item > .arr-contributed { order: 1; margin: 0; padding: 0; border: 0; }
.item > :not(figure, .arr-contributed) { order: 2; grid-column: 1 / -1; padding-block-start: 1.5rem; border-block-start: 1px solid #d5dcd8; }
.found { list-style: none; margin: 0; padding: 0; }
.found a { display: grid; grid-template-columns: 9rem 1fr; gap: 1.5rem; align-items: center; font-size: 1.3rem; }
</style>
</head>
<body>
<?php wp_body_open(); ?>
<header class="site">
<p><?php bloginfo('name'); ?></p>
<form action="<?= esc_url(home_url('/')) ?>" role="search"><input type="search" name="s" value="<?= esc_attr(get_search_query(false)) ?>" aria-label="<?= t('find') ?>"><button><?= t('find') ?></button></form>
</header>
<main>
<?php if (is_singular() && have_posts()) { ?>
<?php the_post(); ?>
<h1><?php the_title(); ?></h1>
<div class="item"><?php the_content(); ?></div>
<?php } else { ?>
<h1><?= is_search() ? t('found title') . ' ' . esc_html(get_search_query(false)) : t('items') ?></h1>
<?php if (!have_posts()) { ?>
<p><?= t('nothing') ?></p>
<?php } ?>
<ul class="found">
<?php while (have_posts()) { ?>
<?php the_post(); ?>
<li><a href="<?php the_permalink(); ?>"><img src="<?= esc_url((string) wp_get_attachment_image_url((int) (get_children(['post_parent' => get_the_ID(), 'post_type' => 'attachment', 'fields' => 'ids'])[0] ?? 0), 'medium')) ?>" alt=""><?php the_title(); ?></a></li>
<?php } ?>
</ul>
<?php } ?>
</main>
<?php wp_footer(); ?>
</body>
</html>
