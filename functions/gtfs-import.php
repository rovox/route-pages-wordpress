<?php
use App\Gtfs\Compiler;
use App\Gtfs\GtfsSource;

function trufi_valid_place($value): string {
    $value = is_string($value) ? trim($value) : '';
    return strcasecmp($value, 'Innominada') && !trufi_is_vehicle_marker($value) ? $value : '';
}

function trufi_gtfs_fields(array $tags, string $headsign): array {
    $from = trufi_valid_place($tags['from'] ?? null) ?: null;
    $to = trufi_valid_place($tags['to'] ?? null) ?: null;
    $description = trim($tags['description'] ?? '');
    $headsign = trim($headsign);
    $variant = trufi_is_vehicle_marker($description) ? $description : null;
    $unknown = null;
    if ($headsign !== '' && strcasecmp($headsign, $to ?? '') && strcasecmp($headsign, 'Innominada')) {
        if (trufi_is_vehicle_marker($headsign) || !strcasecmp($headsign, $description)) {
            $variant ??= $headsign;
        } else {
            $unknown = $headsign;
        }
    }
    return ['from'=>$from, 'to'=>$to, 'variant'=>$variant, 'description'=>$description ?: null,
        'unclassified'=>$unknown, 'returnId'=>null, 'sources'=>[
            'from'=>$from ? 'tags.from' : null, 'to'=>$to ? 'tags.to' : null,
            'variant'=>$variant ? (!strcasecmp($variant,$description) ? 'tags.description' : 'trip_headsign') : null,
            'description'=>$description !== '' ? 'tags.description' : null]];
}

function trufi_gtfs_root(): string {
    return wp_get_upload_dir()['basedir'] . '/trufi-gtfs';
}

function trufi_gtfs_dir(): ?string {
    return get_option(TRUFI_DATA_SOURCE_OPTION, 'graphql') === 'gtfs' ? trufi_gtfs_published_dir() : null;
}

function trufi_gtfs_published_dir(): ?string {
    $state = get_option(TRUFI_GTFS_STATE_OPTION, []);
    $generation = $state['generation'] ?? $state['sha'] ?? '';
    if (!preg_match('/^[a-f0-9]{40}(?:-[a-f0-9-]{36})?$/D', $generation)) return null;
    $dir = trufi_gtfs_root() . '/' . $generation;
    return trufi_gtfs_index($dir) ? $dir : null;
}

function trufi_gtfs_index(string $dir): ?array {
    static $cache = [];
    return $cache[$dir] ??= json_decode((string) @file_get_contents("$dir/index.json"), true);
}

function trufi_gtfs_remove_dir(string $dir): void {
    if (!is_dir($dir)) return;
    foreach (new FilesystemIterator($dir) as $entry) {
        if ($entry->isDir() && !$entry->isLink()) trufi_gtfs_remove_dir($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($dir);
}

function trufi_gtfs_check(): string {
    $root = trufi_gtfs_root();
    if (!wp_mkdir_p($root) || !($lock = fopen("$root/import.lock", 'c'))) throw new RuntimeException('Directorio GTFS no disponible');
    if (!flock($lock, LOCK_EX | LOCK_NB)) {
        fclose($lock);
        return 'Importación en curso';
    }
    $state = get_option(TRUFI_GTFS_STATE_OPTION, []);
    $stage = "$root/tmp-" . wp_generate_uuid4();
    try {
        $source = new GtfsSource(get_option(TRUFI_GTFS_REPO_OPTION, TRUFI_GTFS_DEFAULT_REPO), get_option(TRUFI_GTFS_PATH_OPTION, TRUFI_GTFS_DEFAULT_PATH));
        $commit = $source->latestCommit();
        if (!$commit) throw new RuntimeException('No se pudo comprobar el SHA en GitHub');
        $sha = $commit['sha'];
        $generation = $state['generation'] ?? '';
        if (($state['sha'] ?? '') === $sha && $generation && trufi_gtfs_index("$root/$generation") &&
            count(glob("$root/$generation/[0-9]*.json") ?: []) === ($state['counts']['trips'] ?? 0)) {
            $message = 'Sin cambios';
        } else {
            if (!wp_mkdir_p("$stage/out")) throw new RuntimeException('No se pudo crear el directorio temporal');
            $source->download($sha, "$stage/src");
            $counts = Compiler::compile("$stage/src", "$stage/out");
            $generation = $sha . '-' . wp_generate_uuid4();
            if (!rename("$stage/out", "$root/$generation")) throw new RuntimeException('No se pudo publicar el dataset');
            $previous = $state['generation'] ?? $state['sha'] ?? '';
            $state = $commit + ['generation'=>$generation, 'counts'=>$counts, 'previous'=>$previous, 'imported_at'=>gmdate('c')];
            $message = sprintf('Importadas %d líneas y %d viajes', $counts['lines'], $counts['trips']);
        }
        $state['error'] = '';
        $state['checked_at'] = gmdate('c');
        update_option(TRUFI_GTFS_STATE_OPTION, $state, false);
        if ((get_option(TRUFI_GTFS_STATE_OPTION)['generation'] ?? '') !== $generation) throw new RuntimeException('No se pudo guardar la versión activa');
        foreach (glob("$root/*", GLOB_ONLYDIR) ?: [] as $dir) {
            if (preg_match('/^[a-f0-9]{40}(?:-[a-f0-9-]{36})?$/D', basename($dir)) && !in_array(basename($dir), [$generation,$state['previous'] ?? ''], true)) trufi_gtfs_remove_dir($dir);
        }
        return $message;
    } catch (Throwable $error) {
        $state = get_option(TRUFI_GTFS_STATE_OPTION, []);
        $state['error'] = $error->getMessage();
        $state['checked_at'] = gmdate('c');
        update_option(TRUFI_GTFS_STATE_OPTION, $state, false);
        throw $error;
    } finally {
        trufi_gtfs_remove_dir($stage);
        fclose($lock);
    }
}

add_action('init', static function () {
    if (!wp_next_scheduled(TRUFI_GTFS_CRON_HOOK)) wp_schedule_event(time() + WEEK_IN_SECONDS, 'weekly', TRUFI_GTFS_CRON_HOOK);
});
add_action(TRUFI_GTFS_CRON_HOOK, static function () {
    try { trufi_gtfs_check(); } catch (Throwable $e) { error_log('Trufi GTFS: ' . $e->getMessage()); }
});
add_action('admin_post_trufi_gtfs_check', static function () {
    if (!current_user_can('manage_options')) wp_die('Permiso denegado', '', ['response'=>403]);
    check_admin_referer('trufi_gtfs_check');
    do_action(TRUFI_GTFS_CRON_HOOK);
    wp_safe_redirect(wp_get_referer() ?: admin_url());
    exit;
});
if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('trufi gtfs-check', static function () {
        try { WP_CLI::success(trufi_gtfs_check()); } catch (Throwable $e) { WP_CLI::error($e->getMessage()); }
    });
}
