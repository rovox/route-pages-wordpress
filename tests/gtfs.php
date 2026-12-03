<?php
use App\Gtfs\Compiler;

$dir = get_temp_dir() . 'trufi-test-' . wp_generate_uuid4();
wp_mkdir_p($dir);
$check = static function ($condition, $label) {
    if (!$condition) throw new RuntimeException($label);
    echo "ok   $label\n";
};
try {
    Compiler::compile(__DIR__ . '/fixtures/gtfs-mini', $dir, 2, 5);
    $index = trufi_gtfs_index($dir);
    $blue = $index[10623700]['resolved'];
    $check($blue['from'] === 'Calle Antolín Salinas' && $blue['to'] === 'Santo Domingo' && $blue['variant'] === 'Panter azul', 'MiniBus 46');
    $check($blue['returnId'] === '10626424' && $index[10626424]['resolved']['returnId'] === '10623700', 'Regreso recíproco 46');
    $check($index[9430924]['resolved']['returnId'] === '9430922' && $index[9430922]['resolved']['returnId'] === '9430924', 'Regreso recíproco 119');
    $qa = json_decode(file_get_contents("$dir/qa.json"), true);
    $check(in_array('name_mismatch', $qa[20422057]) && empty($qa[10623700]), 'Solo discrepancias reales');
    $check(trufi_gtfs_fields([], 'Bandera roja')['to'] === null, 'Marca sin destino');
    $check(trufi_gtfs_fields(['to'=>'Olmedo'], 'Olmedo')['to'] === 'Olmedo', 'Olmedo como lugar');
    $check(trufi_gtfs_fields(['description'=>'Olmedo'], 'Olmedo')['variant'] === 'Olmedo', 'Olmedo como identificación');
    $check(trufi_gtfs_fields([], 'Olmedo')['unclassified'] === 'Olmedo', 'Texto ambiguo queda en QA');
    $check(trufi_gtfs_fields(['from'=>'Centro','description'=>'Salida junto al mercado'], '')['variant'] === null, 'Descripción libre separada');
    $check(!trufi_valid_place('Innominada'), 'Referencia sin nombre');
    $httpCalls = [];
    $state = ['sha'=>str_repeat('a', 40), 'generation'=>str_repeat('a',40) . '-' . wp_generate_uuid4(), 'counts'=>['trips'=>5]];
    $dataset = "$dir/trufi-gtfs/" . $state['generation'];
    wp_mkdir_p($dataset);
    foreach (glob("$dir/*.json") as $file) copy($file, "$dataset/" . basename($file));
    $uploads = static fn($paths) => array_merge($paths, ['basedir'=>$dir]);
    $readState = static function () use (&$state) { return $state; };
    // Capture option updates without changing this installation's active version.
    $writeState = static function ($new, $old) use (&$state) { $state = $new; return $old; };
    $sha = $state['sha'];
    $http = static function ($pre, $args, $url) use (&$httpCalls, &$sha) {
        $httpCalls[] = $url;
        if (!str_starts_with($url, 'https://api.github.com/')) return new WP_Error('offline', 'Interrupted download');
        return ['response'=>['code'=>200], 'body'=>json_encode([['sha'=>$sha, 'commit'=>['committer'=>['date'=>'2026-10-29T21:44:23Z']]]])];
    };
    add_filter('upload_dir', $uploads);
    add_filter('pre_option_' . TRUFI_GTFS_STATE_OPTION, $readState);
    add_filter('pre_update_option_' . TRUFI_GTFS_STATE_OPTION, $writeState, 10, 2);
    add_filter('pre_http_request', $http, 10, 3);
    try {
        $check(trufi_gtfs_check() === 'Sin cambios' && count($httpCalls) === 1, 'Un control de SHA, cero descargas');
        $sha = str_repeat('b', 40);
        try { trufi_gtfs_check(); } catch (RuntimeException $expected) {}
        $check($state['sha'] !== $sha && !empty($state['error']) && is_file("$dataset/index.json"), 'Descarga interrumpida conserva la versión');
    } finally {
        remove_filter('upload_dir', $uploads);
        remove_filter('pre_option_' . TRUFI_GTFS_STATE_OPTION, $readState);
        remove_filter('pre_update_option_' . TRUFI_GTFS_STATE_OPTION, $writeState);
        remove_filter('pre_http_request', $http);
    }
} finally {
    trufi_gtfs_remove_dir($dir);
}
