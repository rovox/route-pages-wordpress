<?php
namespace App\Gtfs;

use RuntimeException;

final class Compiler {
    private static function rows(string $dir, string $table, string $columns): \Generator {
        $file = fopen("$dir/gtfs/$table.txt", 'rb');
        if (!$file) throw new RuntimeException("Falta $table");
        try {
            $header = fgetcsv($file, 0, ',', '"', '');
            if (!$header || array_diff(explode(' ', $columns), $header)) throw new RuntimeException("Cabecera inválida: $table");
            while (($row = fgetcsv($file, 0, ',', '"', '')) !== false) {
                if (count($row) !== count($header)) throw new RuntimeException("Fila incompleta: $table");
                yield array_combine($header, $row);
            }
        } finally {
            fclose($file);
        }
    }

    private static function point($lat, $lon): array {
        if (!is_numeric($lat) || !is_numeric($lon) || abs($lat) > 90 || abs($lon) > 180) throw new RuntimeException('Coordenadas inválidas');
        return ['lat' => (float)$lat, 'lon' => (float)$lon];
    }

    public static function write(string $path, array $data): void {
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if (file_put_contents($path, $json) !== strlen($json)) throw new RuntimeException("Escritura incompleta: $path");
    }

    public static function compile(string $src, string $out, int $minLines = 50, int $minTrips = 300): array {
        $json = static fn($file) => json_decode(file_get_contents("$src/$file.json"), true, 512, JSON_THROW_ON_ERROR);
        $tags = array_column($json('log'), 'tags', 'id');
        $streets = $json('stops');
        if (!$tags || !is_array($streets) || !$streets) throw new RuntimeException('Datos OSM incompletos');
        $agencies = $routes = $stops = $times = $shapes = $patterns = $groups = $qa = [];
        foreach (self::rows($src, 'agency', 'agency_id agency_name') as $r) $agencies[$r['agency_id']] = $r['agency_name'];
        foreach (self::rows($src, 'routes', 'route_id agency_id route_short_name route_long_name route_type') as $r) {
            $agency = $agencies[$r['agency_id']] ?? throw new RuntimeException('Sindicato inexistente');
            $routes[$r['route_id']] = ['gtfsId'=>$r['route_id'], 'shortName'=>$r['route_short_name'], 'longName'=>$r['route_long_name'], 'mode'=>[0=>'TRAM', 2=>'RAIL', 3=>'BUS', 6=>'GONDOLA'][$r['route_type']] ?? 'OTHER', 'agency'=>['name'=>$agency]];
        }
        foreach (self::rows($src, 'stops', 'stop_id stop_name stop_lat stop_lon') as $r) {
            $names = array_filter($streets[$r['stop_id']] ?? [], 'trufi_valid_place');
            $name = $names ? implode(' y ', array_unique($names)) : trufi_valid_place($r['stop_name']);
            $stops[$r['stop_id']] = self::point($r['stop_lat'], $r['stop_lon']) + ['code'=>$r['stop_id'], 'name'=>$name, 'source'=>$names ? 'stops.json' : 'stop_name'];
        }
        foreach (self::rows($src, 'stop_times', 'trip_id stop_sequence stop_id') as $r) {
            if (!isset($stops[$r['stop_id']]) || !ctype_digit($r['stop_sequence'])) throw new RuntimeException('Referencia de punto inválida');
            if (isset($times[$r['trip_id']][(int)$r['stop_sequence']])) throw new RuntimeException('Secuencia de puntos duplicada');
            $times[$r['trip_id']][(int)$r['stop_sequence']] = $r['stop_id'];
        }
        // Pack the raw geometry so only one trip's expanded points occupy memory at a time.
        foreach (self::rows($src, 'shapes', 'shape_id shape_pt_sequence shape_pt_lat shape_pt_lon') as $r) {
            $p = self::point($r['shape_pt_lat'], $r['shape_pt_lon']);
            if (!ctype_digit($r['shape_pt_sequence'])) throw new RuntimeException('Secuencia de trazado inválida');
            $key = $r['shape_id'];
            $shapes[$key] ??= '';
            $shapes[$key] .= pack('Ldd', $r['shape_pt_sequence'], $p['lat'], $p['lon']);
        }
        foreach (self::rows($src, 'trips', 'trip_id route_id shape_id trip_headsign') as $r) {
            $id = $r['trip_id'];
            if (!ctype_digit($id) || isset($patterns[$id]) || !isset($routes[$r['route_id']], $times[$id], $shapes[$r['shape_id']])) throw new RuntimeException("Viaje incompleto: $id");
            $osm = $tags[$id] ?? [];
            $fields = trufi_gtfs_fields($osm, $r['trip_headsign']);
            foreach (['from','to'] as $field) if (!$fields[$field]) $qa[$id][] = "missing_$field";
            if ($fields['unclassified']) $qa[$id][] = ['headsign'=>$fields['unclassified']];
            $ends = explode('→', preg_replace('/^[^:→]+:\s*/u', '', $osm['name'] ?? ''));
            if (count($ends) === 2 && (trufi_normalize_place($ends[0]) !== trufi_normalize_place($fields['from'] ?? '') || trufi_normalize_place($ends[1]) !== trufi_normalize_place($fields['to'] ?? ''))) $qa[$id][] = 'name_mismatch';
            $pattern = ['code'=>$id, 'route'=>$routes[$r['route_id']], 'headsign'=>$r['trip_headsign'], 'name'=>$osm['name'] ?? '', 'resolved'=>$fields];
            $refs = $geometry = [];
            ksort($times[$id], SORT_NUMERIC);
            $previous = null;
            foreach ($times[$id] as $stopId) {
                $point = $stops[$stopId];
                if ($point['name'] !== '' && $point['name'] !== $previous) $refs[] = $point;
                $previous = $point['name'];
            }
            $binary = $shapes[$r['shape_id']];
            for ($offset = 0; $offset < strlen($binary); $offset += 20) {
                $point = unpack('Lseq/dlat/dlon', $binary, $offset);
                $seq = $point['seq'];
                unset($point['seq']);
                if (isset($geometry[$seq])) throw new RuntimeException('Secuencia de trazado duplicada');
                $geometry[$seq] = $point;
            }
            ksort($geometry, SORT_NUMERIC);
            if (count($geometry) < 2) throw new RuntimeException("Trazado incompleto: $id");
            self::write("$out/$id.json", ['geometry'=>array_values($geometry), 'stops'=>$refs]);
            $patterns[$id] = $pattern;
            if ($fields['from'] && $fields['to']) {
                $key = [$r['route_id'], $fields['variant'], trufi_normalize_place($fields['from']), trufi_normalize_place($fields['to'])];
                $groups[serialize($key)][] = $id;
            }
        }
        if (count($patterns) < $minTrips || count(array_unique(array_column(array_column($patterns,'route'),'gtfsId'))) < $minLines) throw new RuntimeException('Dataset incompleto');
        foreach ($groups as $key => $ids) {
            [$line,$variant,$from,$to] = unserialize($key, ['allowed_classes'=>false]);
            $reverse = $groups[serialize([$line,$variant,$to,$from])] ?? [];
            if ($from !== $to && count($ids) === 1 && count($reverse) === 1) $patterns[$ids[0]]['resolved']['returnId'] = $reverse[0];
        }
        self::write("$out/index.json", $patterns);
        self::write("$out/qa.json", $qa);
        return ['lines'=>count($routes), 'trips'=>count($patterns), 'qa'=>count($qa)];
    }
}
