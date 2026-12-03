<?php

use App\Providers\TrufiRoutesSitemapProvider;

function register_trufi_sitemap_provider()
{
  require(plugin_dir_path(__FILE__) . '../App/Providers/TrufiRoutesSitemapProvider.php');

  $provider = new TrufiRoutesSitemapProvider();
  wp_register_sitemap_provider($provider->get_name(), $provider);
}
add_filter('init', 'register_trufi_sitemap_provider');

// Yoast replaces the core sitemap index when its XML feature is enabled.
add_action('init', function () {
    add_rewrite_tag('%trufi_routes_xml%', '([1-9][0-9]*)');
    add_rewrite_rule('^trufi-routes-sitemap-([1-9][0-9]*)\.xml$', 'index.php?trufi_routes_xml=$matches[1]', 'top');
}, 9);

add_filter('wpseo_sitemap_index', function (string $xml): string {
    if (!get_option('blog_public') || !get_option(TRUFI_MAP_PAGE_ID_OPTION)) {
        return $xml;
    }
    $provider = new TrufiRoutesSitemapProvider();
    for ($page = 1; $page <= $provider->get_max_num_pages(); $page++) {
        $xml .= '<sitemap><loc>' . esc_xml(home_url("/trufi-routes-sitemap-$page.xml")) . '</loc></sitemap>' . "\n";
    }
    return $xml;
});

add_action('template_redirect', function () {
    $page = (int) get_query_var('trufi_routes_xml');
    if ($page < 1) return;
    $provider = new TrufiRoutesSitemapProvider();
    $urls = get_option('blog_public') && get_option(TRUFI_MAP_PAGE_ID_OPTION) && $page <= $provider->get_max_num_pages()
        ? $provider->get_url_list($page)
        : [];
    if (!$urls) {
        status_header(404);
        exit;
    }
    status_header(200);
    header('Content-Type: application/xml; charset=UTF-8');
    header('X-Robots-Tag: noindex, follow', true);
    echo (new WP_Sitemaps_Renderer())->get_sitemap_xml($urls);
    exit;
}, 0);
