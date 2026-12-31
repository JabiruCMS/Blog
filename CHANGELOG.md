# Blog Module

## v13.1.1 (2026-12-30)
 * the tags of the older asgardcms/blog-module are converted by a migration; a site that switches needs no command

## v13.1 (2026-12-30)
 * [FEATURE] posts have an order within their category. Drag&drop support for ordering.
 * [FEATURE] categories have a description
 * [FEATURE] posts have an image for social networks (media zone `social`)
 * [FEATURE] a post can be copied: a draft with its texts, tags, media and content blocks
 * [FEATURE] `blog:convert-tags` copies the tags of the older asgardcms/blog-module into the Tag module; the readme has the steps for switching a site

## v13.0.3 (2026-12-30)
 * Czech wording: "Upravit" instead of "Editovat"

## v13.0.2 (2026-12-30)
 * [BUG] English labels of the post form that were in Czech

## v13.0.1 (2026-12-30)
 * [BUG] Czech labels of the category and tag permissions

## v13.0 (2026-12-06)
 * JabiruCMS 13: Laravel 13 and PHP 8.5
 * categories can be tagged; they share the posts' tags

## v9.0 (2026-09-11)
 * JabiruCMS on Laravel 9
 * posts have an intro text and a preview link

## v3.0.1@unreleased
 * [ADDED] Read the sidebar position from configuration file, default to 15
 * [CHANGED] Removed usages of <code>URL::route()</code> in favor of <code>route()</code>
 * [REMOVED] Removing tag routes, controllers and permissions

## v3.0.0
 * [ADDED] AsgardCMS v3 support
 * [CHANGED] Tags are new set using the Tag module (BC)
 * [CHANGED] Allow the latest posts widget to be included on its own
 * [CHANGED] Move blog sidebar link under pages
 * [REMOVED] Remove all old blog tag mentions

## v2.2.0
 * [CHANGED] Register the blog sidebar via event handler

## v2.1.0
 * [ADDED] Creating new hook when a post is creating
 * [ADDED] Creating new hook when a post is updating
 * [ADDED] Adding new <code>PostContentIsRendering</code> hook
 * [ADDED] Moving translations from Translation module back to Block
 * [CHANGED] Using new <code>@editor</code> blade directive for wysiwyg

## v2.0
 * [ADDED] Laravel 5.4 compatibility
 * [ADDED] API endpoints to manage Blog Categories
 * [CHANGED] Using new more flexible way of handle permissions via middleware
 * [CHANGED] Removing api resource controller to manual route definition
 * [CHANGED] Adding api protection via api tokens
 * [CHANGED] Adding method to get the thumbnail attribute on the <code>Post</code> entity
 * [CHANGED] Using the new blade directives for the media on blog posts
 * [REMOVED] Removing laracasts/flash dependency
 * [REMOVED] Requiring selectize manually in create/edit views. Now loaded by default.
