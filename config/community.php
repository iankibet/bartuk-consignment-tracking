<?php

return [
    /*
    | Public spaces can be read without signing in. This decides whether
    | search engines may index those pages (robots meta on /explore pages).
    | On by default so public conversations can be found; members-only
    | spaces and locked posts are always marked noindex.
    */
    'public_indexing' => (bool) env('COMMUNITY_PUBLIC_INDEXING', true),
];
