<?php global $plugin_url; ?>
<div class="wrap">
    <h1><img src="<?php echo $plugin_url . '/assets/img/trufi-logo.svg' ?>" alt="Trufi Logo"/>&nbsp;<?php echo esc_html(get_admin_page_title()); ?></h1>

    <?php $gtfs = get_option(TRUFI_GTFS_STATE_OPTION, []); ?>
    <h2>Datos de recorridos de GitHub</h2>
    <p><?php echo esc_html($gtfs['error'] ?? ''); ?> <?php echo esc_html(isset($gtfs['sha']) ? sprintf('%s · %d viajes · última revisión %s', substr($gtfs['sha'],0,12), $gtfs['counts']['trips'], $gtfs['checked_at']) : 'Sin importación publicada'); ?></p>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="trufi_gtfs_check">
        <?php wp_nonce_field('trufi_gtfs_check'); submit_button('Comprobar ahora', 'secondary'); ?>
    </form>
    <h2><?php _e('Estado del plugin', 'TrufiApi-maps'); ?></h2>
    <p class="description"><?php _e('Comprobaciones de solo lectura de la API, los datos, la página base, robots.txt, el sitemap y la caché. Se ejecutan al abrir esta página.', 'TrufiApi-maps'); ?></p>
    <table class="widefat striped trufi-status-table" style="max-width: 960px;">
        <thead>
            <tr>
                <th style="width: 200px;"><?php _e('Comprobación', 'TrufiApi-maps'); ?></th>
                <th style="width: 110px;"><?php _e('Estado', 'TrufiApi-maps'); ?></th>
                <th><?php _e('Detalle y qué hacer', 'TrufiApi-maps'); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($status_checks as $check):
            $labels = ['ok' => __('OK', 'TrufiApi-maps'), 'warning' => __('Aviso', 'TrufiApi-maps'), 'error' => __('Error', 'TrufiApi-maps')];
            $colors = ['ok' => '#2e7d32', 'warning' => '#b26a00', 'error' => '#c62828'];
        ?>
            <tr>
                <td><strong><?php echo esc_html($check['label']); ?></strong></td>
                <td><span style="color: <?php echo $colors[$check['status']]; ?>; font-weight: 600;"><?php echo esc_html($labels[$check['status']]); ?></span></td>
                <td>
                    <?php echo esc_html($check['detail']); ?>
                    <?php if ($check['hint'] !== ''): ?>
                        <br><span class="description"><?php echo esc_html($check['hint']); ?></span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p><a class="button" href="<?php echo esc_url(add_query_arg('trufi_recheck', time())); ?>"><?php _e('Volver a comprobar', 'TrufiApi-maps'); ?></a></p>

    <h2><?php _e('Configuración', 'TrufiApi-maps'); ?></h2>
    <form method="post" action="">
        <?php wp_nonce_field('trufi_api_options_nonce', 'trufi_api_options_nonce'); ?>
        <table class="form-table">
            <tr>
                <th scope="row">
                    <label for="trufi_api_url"><?php _e('API url', 'TrufiApi-maps'); ?></label>
                </th>
                <td>
                    <input type="text" name="trufi_api_url" id="trufi_api_url" value="<?php echo esc_attr($api_url); ?>" class="large-text">
                    <p class="description"><?php _e('Enter the URL of the Trufi Graphql API.', 'TrufiApi-maps'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="trufi_site_description"><?php _e('Marketing Call to Action', 'TrufiApi-maps'); ?></label>
                </th>
                <td>
                    <input type="text" name="trufi_site_description" id="trufi_site_description" value="<?php echo esc_attr($site_description); ?>"
                           maxlength="200" class="large-text">
                    <p class="description"><span id="chars_left">200</span> <?php _e('characters remaining', 'TrufiApi-maps'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="trufi_line_color"><?php _e('Line color', 'TrufiApi-maps'); ?></label>
                </th>
                <td>
                    <input type="text" name="trufi_line_color" id="trufi_line_color" value="<?php echo esc_attr($line_color); ?>" class="line-color-field">
                    <p class="description"><?php _e('Choose a color for the track line.', 'TrufiApi-maps'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="trufi_line_weight"><?php _e('Line Weight', 'TrufiApi-maps'); ?></label>
                </th>
                <td>
                    <input type="number" name="trufi_line_weight" id="trufi_line_weight" value="<?php echo esc_attr($line_weight); ?>" class="small-text"
                           min="1" max="10">
                    <p class="description"><?php _e('Enter the line weight (1-10).', 'TrufiApi-maps'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="trufi_google_play_url"><?php _e('Google Play Store URL', 'TrufiApi-maps'); ?></label>
                </th>
                <td>
                    <input type="text" name="trufi_google_play_url" id="trufi_google_play_url" value="<?php echo esc_attr($google_play_url); ?>"
                           class="large-text">
                    <p class="description"><?php _e('Enter the URL of your app in the Google Play Store.', 'TrufiApi-maps'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="trufi_apple_store_url"><?php _e('Apple Store URL', 'TrufiApi-maps'); ?></label>
                </th>
                <td>
                    <input type="text" name="trufi_apple_store_url" id="trufi_apple_store_url" value="<?php echo esc_attr($apple_store_url); ?>"
                           class="large-text">
                    <p class="description"><?php _e('Enter the URL of your app in the Apple App Store.', 'TrufiApi-maps'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="trufi_google_play_image"><?php _e('Google Play Store Image', 'TrufiApi-maps'); ?></label>
                </th>
                <td>
                    <input type="hidden" name="trufi_google_play_image" id="trufi_google_play_image" value="<?php echo esc_attr($google_play_image); ?>">
                    <button type="button" class="upload_image_button button"><?php _e('Upload Image', 'TrufiApi-maps'); ?></button>
                    <p class="description"><?php _e('Upload an image for the Google Play Store button.', 'TrufiApi-maps'); ?></p>
                    <img id="trufi_google_play_image_preview" src="<?php echo esc_attr($google_play_image); ?>"
                         alt="Google Play Store Image"
                         style="<?php echo(empty($google_play_image) ? 'display: none;' : ''); ?> max-width: 200px; max-height: 200px;">
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="trufi_apple_store_image"><?php _e('Apple Store Image', 'TrufiApi-maps'); ?></label>
                </th>
                <td>
                    <input type="hidden" name="trufi_apple_store_image" id="trufi_apple_store_image" value="<?php echo esc_attr($apple_store_image); ?>">
                    <button type="button" class="upload_image_button button"><?php _e('Upload Image', 'TrufiApi-maps'); ?></button>
                    <p class="description"><?php _e('Upload an image for the Apple Store button.', 'TrufiApi-maps'); ?></p>
                    <img id="trufi_apple_store_image_preview" src="<?php echo esc_attr($apple_store_image); ?>"
                         alt="Apple Store Image"
                         style="<?php echo(empty($apple_store_image) ? 'display: none;' : ''); ?> max-width: 200px; max-height: 200px;">
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="trufi_map_page_id"><?php _e('Base Page for Maps', 'TrufiApi-maps'); ?></label>
                </th>
                <td>
                    <?php wp_dropdown_pages(['name'              => 'trufi_map_page_id',
                                             'id'                => 'trufi_map_page_id',
                                             'show_option_none'  => 'Select Page',
                                             'option_none_value' => 0,
                                             'selected'          => $map_page_id,
                    ]) ?>
                    <p class="description"><?php _e('Choose the base page to use for the map pages.', 'TrufiApi-maps'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="trufi_data_source">Fuente de recorridos</label></th>
                <td>
                    <?php $source = get_option(TRUFI_DATA_SOURCE_OPTION, 'graphql'); ?>
                    <select id="trufi_data_source" name="trufi_data_source">
                        <option value="graphql" <?php selected($source, 'graphql'); ?>>GraphQL</option>
                        <option value="gtfs" <?php selected($source, 'gtfs'); ?> <?php disabled(!trufi_gtfs_published_dir()); ?>>GTFS de GitHub</option>
                    </select>
                    <?php if ($map_page_id && ($index_url = get_permalink($map_page_id))): ?>
                        <p><a href="<?php echo esc_url($index_url); ?>">Abrir catálogo de rutas</a></p>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="trufi_cache_ttl"><?php _e('Cache TTL (Hours)', 'TrufiApi-maps'); ?></label>
                </th>
                <td>
                    <input type="number" name="trufi_cache_ttl" id="trufi_cache_ttl" value="<?php echo esc_attr($cache_ttl); ?>" min="0" step="1" class="small-text">
                    <p class="description"><?php _e('Enter the time to live (in hours) for the sitemap cache. Set to 0 to disable.', 'TrufiApi-maps'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="trufi_map_center_lat"><?php _e('Default Map Center', 'TrufiApi-maps'); ?></label>
                </th>
                <td>
                    <input type="text" name="trufi_map_center_lat" id="trufi_map_center_lat" value="<?php echo esc_attr($map_center_lat); ?>" class="small-text" placeholder="Latitude">
                    <input type="text" name="trufi_map_center_lng" id="trufi_map_center_lng" value="<?php echo esc_attr($map_center_lng); ?>" class="small-text" placeholder="Longitude">
                    <input type="number" name="trufi_map_zoom" id="trufi_map_zoom" value="<?php echo esc_attr($map_zoom); ?>" min="1" max="20" class="small-text" placeholder="Zoom">
                    <p class="description"><?php _e('Latitude, longitude and zoom level used to center the routes index map before a route is selected.', 'TrufiApi-maps'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="trufi_sindicatos_url"><?php _e('Sindicatos data URL', 'TrufiApi-maps'); ?></label>
                </th>
                <td>
                    <input type="text" name="trufi_sindicatos_url" id="trufi_sindicatos_url" value="<?php echo esc_attr($sindicatos_url); ?>" class="large-text">
                    <p class="description"><?php _e('JSON dataset of transport operators ("sindicatos") built from OpenStreetMap. Used for the Sindicatos count, the sindicato filter/grouping on the routes index and each route\'s origin. Leave empty to disable.', 'TrufiApi-maps'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="trufi_show_location"><?php _e('Location button', 'TrufiApi-maps'); ?></label>
                </th>
                <td>
                    <label>
                        <input type="checkbox" name="trufi_show_location" id="trufi_show_location" value="1" <?php checked($show_location, '1'); ?>>
                        <?php _e('Show the "Mi ubicación" button on the maps', 'TrufiApi-maps'); ?>
                    </label>
                    <p class="description"><?php _e('Uses the browser GPS, falling back to an approximate IP-based location if GPS is unavailable.', 'TrufiApi-maps'); ?></p>
                </td>
            </tr>
        </table>
        <?php submit_button(__('Save Changes', 'TrufiApi-maps')); ?>
    </form>
</div>
