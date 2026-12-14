<?php

return [
    /*
     * Writing and case studies are public only while this is true. When false, guests get a 404 on
     * those pages, the sitemap, feed, llms.txt and IndexNow list no posts, and only admins can open them
     * (served noindex and uncached). Turning it back on restores the same URLs.
     */
    'posts_public' => (bool) env('POSTS_PUBLIC', false),
];
