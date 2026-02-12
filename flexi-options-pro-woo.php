<?php
/**
 * Plugin Name: FlexiOptions Pro V11
 * Description: Gestión avanzada con herencia por categorías, inventario y estilos pulidos.
 * Version:     11.0.6
 * Author:      Christian Laurian
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// 1. MENÚS Y ADMINISTRACIÓN
add_action('admin_menu', function() {
    add_submenu_page(null, 'Opciones', 'Opciones', 'manage_options', 'flexi_individual', 'mgp_render_v11_page');
    add_submenu_page('edit.php?post_type=product', 'Flexi Categorías', 'Flexi Categorías', 'manage_options', 'flexi_categories', 'mgp_render_v11_cat_page');
});

// Columnas en la lista de WooCommerce
add_filter('manage_edit-product_columns', function($columns) {
    $new_columns = [];
    foreach ($columns as $key => $value) {
        $new_columns[$key] = $value;
        if ($key === 'name') $new_columns['mgp_inv_col'] = 'Opciones Flexi';
    }
    return $new_columns;
});

add_action('manage_product_posts_custom_column', function($column, $post_id) {
    if ($column === 'mgp_inv_col') {
        $url = admin_url('admin.php?page=flexi_individual&product_id=' . $post_id);
        $datos = get_post_meta($post_id, '_mgp_data_v5', true);
        $color = !empty($datos) ? '#2ecc71' : '#e67e22';
        $texto = !empty($datos) ? 'EDITAR' : 'CONFIGURAR';
        echo '<a href="' . $url . '" class="button" style="background:'.$color.'; color:#fff; border:none; font-weight:bold;">'.$texto.'</a>';
    }
}, 10, 2);

add_action('admin_head', function() {
    echo '<style>
        .column-mgp_inv_col { width: 130px !important; white-space: nowrap !important; vertical-align: middle !important; }
        .column-mgp_inv_col .button { display: inline-block !important; margin: 5px 0 !important; text-align: center; min-width: 95px; font-size: 11px !important; height: 28px !important; line-height: 26px !important; }
        th#mgp_inv_col a { display: inline-block !important; padding-right: 15px !important; }
        .mgp-grupo-box { background: #fff; border: 1px solid #ccd0d4; padding: 20px; margin-bottom: 20px; border-radius: 8px; }
        .mgp-item-row { display: grid; grid-template-columns: 1fr 100px 50px 40px; gap: 10px; margin-bottom: 8px; align-items: center; }
    </style>';
});

// 2. LÓGICA DE FUSIÓN DE DATOS
function mgp_get_merged_data($product_id) {
    $final_data = [];
    $terms = get_the_terms($product_id, 'product_cat');
    if ($terms) {
        foreach ($terms as $term) {
            $cat_data = get_option("_mgp_cat_data_" . $term->term_id) ?: [];
            if (!empty($cat_data)) $final_data = array_merge($final_data, $cat_data);
        }
    }
    $prod_data = get_post_meta($product_id, '_mgp_data_v5', true) ?: [];
    return array_merge($final_data, $prod_data);
}

// 3. FRONTEND: AUTO-INSERCIÓN
add_action('woocommerce_before_add_to_cart_button', function() {
    $data = mgp_get_merged_data(get_the_ID());
    if (empty($data)) return;
    ?>
    <div class="flexi-fe-wrap" style="background:#fff; padding:15px; border:1px solid #eee; border-radius:8px; margin-bottom:15px;">
        <?php foreach ($data as $g) : ?>
            <div class="mgp-group-fe" data-required="<?php echo ($g['required'] ?? 'no') === 'yes' ? 'true' : 'false'; ?>" data-title="<?php echo esc_attr($g['titulo']); ?>" style="margin-bottom:12px;">
                <p style="margin-bottom:5px;"><strong><?php echo esc_html($g['titulo']); ?> <?php echo ($g['required'] ?? 'no') === 'yes' ? '<span style="color:red;">*</span>' : ''; ?></strong></p>
                <div style="display:flex; flex-wrap:wrap; gap:8px;">
                    <?php foreach ($g['items'] as $it) : if (($it['stock'] ?? 'yes') !== 'yes') continue; ?>
                        <label style="border:1px solid #ccc; padding:5px 10px; border-radius:4px; font-size:13px; cursor:pointer; background:#fff;">
                            <input type="checkbox" name="user_opt[]" value="<?php echo esc_attr($it['nombre']); ?>"> 
                            <?php echo esc_html($it['nombre']); ?> <?php if($it['precio'] > 0) echo '(+$'.number_format($it['precio'], 2).')'; ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <script>
        document.querySelector('form.cart')?.addEventListener('submit', function(e) {
            let valid = true;
            document.querySelectorAll('.mgp-group-fe[data-required="true"]').forEach(group => {
                if (!group.querySelector('input:checked')) {
                    alert('Por favor selecciona una opción en: ' + group.dataset.title);
                    valid = false;
                }
            });
            if (!valid) e.preventDefault();
        });
    </script>
    <?php
});

// 4. PÁGINAS DEL DASHBOARD (Categoría y Producto)
function mgp_render_v11_cat_page() {
    $categories = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false]);
    
    if (isset($_POST['quick_save_cat'])) {
        $cat_id = intval($_POST['quick_save_cat']);
        update_option("_mgp_cat_data_" . $cat_id, mgp_save_logic());
        echo '<div class="updated"><p>Categoría actualizada con éxito.</p></div>';
    }

    echo '<div class="wrap"><h1>Editor Maestro de Categorías</h1>';
    
    // BARRA DE BÚSQUEDA FIJA
    echo '<div style="position: sticky; top: 32px; z-index: 100; background: #f0f0f1; padding: 15px 0;">';
    echo '<input type="text" id="mgp-search" placeholder="🔍 Buscar categoría" style="width: 100%; padding: 12px; font-size: 16px; border-radius: 8px; border: 2px solid #2271b1; box-shadow: 0 4px 6px rgba(0,0,0,0.1);">';
    echo '</div>';

    echo '<div id="mgp-categories-container" style="margin-top: 20px;">';
    foreach ($categories as $c) {
        $grupos = get_option("_mgp_cat_data_" . $c->term_id) ?: [];
        $has_data = !empty($grupos);
        $border = $has_data ? '#2ecc71' : '#ccc';
        
        // Añadimos la clase 'mgp-cat-item' y el atributo data-name para el filtro
        echo '<div class="mgp-cat-item mgp-cat-block" data-name="'.strtolower(esc_attr($c->name)).'" style="background:#fff; border:1px solid '.$border.'; border-radius:10px; padding:20px; margin-bottom:30px; box-shadow:0 2px 10px rgba(0,0,0,0.05);">';
        echo '<h2 style="margin-top:0; color:#2271b1; border-bottom:1px solid #eee; padding-bottom:10px;">Categoría: '.esc_html($c->name).'</h2>';
        
        mgp_draw_quick_editor($grupos, $c->term_id);
        echo '</div>';
    }
    echo '</div></div>';
    
    // SCRIPT DE FILTRADO EN TIEMPO REAL
    ?>
    <script>
    jQuery(document).ready(function($){
        // Lógica del Buscador
        $('#mgp-search').on('keyup', function() {
            var value = $(this).val().toLowerCase();
            $('.mgp-cat-item').filter(function() {
                $(this).toggle($(this).data('name').indexOf(value) > -1);
            });
        });

        // Lógica de botones (Add Group/Item)
        $(document).on('click', '.add-g', function(){
            var cid = $(this).data('cid');
            var container = $('#flexi-container-' + cid);
            var i = container.find('.mgp-grupo-box').length;
            container.append('<div class="mgp-grupo-box" style="border: 1px dashed #bbb; padding:15px; margin-bottom:10px; background:#fcfcfc;"><input type="text" name="grupo_tit['+i+']" placeholder="Nuevo Grupo"> <div class="items-list"></div><button type="button" class="add-i button button-small" data-gi="'+i+'" data-cid="'+cid+'">+ Opción</button></div>');
        });

        $(document).on('click', '.add-i', function(){
            var gi = $(this).data('gi'), cid = $(this).data('cid');
            var list = $(this).siblings('.items-list');
            var oi = list.find('.mgp-item-row').length;
            list.append('<div class="mgp-item-row" style="margin-bottom:5px;"><input type="text" name="opt_nom['+gi+'][]" placeholder="Nombre"> <input type="number" name="opt_pre['+gi+'][]" value="0.00" step="0.01"> <label style="font-size:11px;"><input type="checkbox" name="opt_stk['+gi+']['+oi+']" value="yes" checked> Stock</label> <button type="button" class="del-i">&times;</button></div>');
        });

        $(document).on('click', '.del-i', function(){ $(this).parent().remove(); });
    });
    </script>
    <?php
}

// Nueva función para dibujar editores múltiples en una sola pantalla
function mgp_draw_quick_editor($grupos, $cat_id) {
    ?>
    <form method="post">
        <input type="hidden" name="quick_save_cat" value="<?php echo $cat_id; ?>">
        <div id="flexi-container-<?php echo $cat_id; ?>">
            <?php foreach ($grupos as $gi => $g) : ?>
                <div class="mgp-grupo-box" style="border: 1px dashed #bbb; padding:15px; margin-bottom:10px; background:#fcfcfc;">
                    <input type="text" name="grupo_tit[<?php echo $gi; ?>]" value="<?php echo esc_attr($g['titulo']); ?>" placeholder="Título del Grupo" style="font-weight:bold;">
                    <label><input type="checkbox" name="grupo_req[<?php echo $gi; ?>]" value="yes" <?php checked($g['required']??'no','yes');?>> Obligatorio</label>
                    
                    <div class="items-list" style="margin-top:10px;">
                        <?php foreach ($g['items'] as $oi => $it) : ?>
                            <div class="mgp-item-row" style="margin-bottom:5px;">
                                <input type="text" name="opt_nom[<?php echo $gi; ?>][]" value="<?php echo esc_attr($it['nombre']); ?>" placeholder="Nombre" style="width:100%">
                                <input type="number" name="opt_pre[<?php echo $gi; ?>][]" value="<?php echo $it['precio']; ?>" step="0.01" style="width:80px">
                                <label style="font-size:11px;"><input type="checkbox" name="opt_stk[<?php echo $gi; ?>][<?php echo $oi; ?>]" value="yes" <?php checked($it['stock'],'yes');?>> Stock</label>
                                <button type="button" class="del-i" style="color:red; background:none; border:none; cursor:pointer;">&times;</button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="add-i button button-small" data-gi="<?php echo $gi; ?>" data-cid="<?php echo $cat_id; ?>">+ Opción</button>
                </div>
            <?php endforeach; ?>
        </div>
        <div style="margin-top:15px; display:flex; justify-content: space-between;">
            <button type="button" class="add-g button" data-cid="<?php echo $cat_id; ?>">+ Nuevo Grupo en <?php echo get_term($cat_id)->name; ?></button>
            <input type="submit" class="button button-primary" value="Guardar cambios en esta categoría">
        </div>
    </form>
    <?php
}

// Lógica de guardado específica para esta vista masiva
function mgp_save_logic_by_id($id) {
    // Esta función captura los datos del POST específico de la categoría guardada
    return mgp_save_logic(); 
}

// 5. LÓGICA DE GUARDADO Y DIBUJO DEL EDITOR
function mgp_save_logic() {
    $data = [];
    if (isset($_POST['grupo_tit'])) {
        foreach ($_POST['grupo_tit'] as $gi => $tit) {
            if (empty($tit)) continue;
            $items = [];
            if (isset($_POST['opt_nom'][$gi])) {
                foreach ($_POST['opt_nom'][$gi] as $oi => $nom) {
                    if (empty($nom)) continue;
                    $items[] = ['nombre' => sanitize_text_field($nom), 'precio' => floatval($_POST['opt_pre'][$gi][$oi]), 'stock' => isset($_POST['opt_stk'][$gi][$oi]) ? 'yes' : 'no'];
                }
            }
            $data[] = ['titulo' => $tit, 'required' => isset($_POST['grupo_req'][$gi])?'yes':'no', 'items' => $items];
        }
    }
    return $data;
}

function mgp_draw_editor($grupos) {
    ?>
    <form method="post">
        <div id="flexi-container">
            <?php foreach ($grupos as $gi => $g) : ?>
                <div class="mgp-grupo-box">
                    <input type="text" name="grupo_tit[<?php echo $gi; ?>]" value="<?php echo esc_attr($g['titulo']); ?>" placeholder="Título del Grupo" style="font-weight:bold;">
                    <label><input type="checkbox" name="grupo_req[<?php echo $gi; ?>]" value="yes" <?php checked($g['required']??'no','yes');?>> Obligatorio</label>
                    <div class="items-list" style="margin-top:15px;">
                        <?php foreach ($g['items'] as $oi => $it) : ?>
                            <div class="mgp-item-row">
                                <input type="text" name="opt_nom[<?php echo $gi; ?>][]" value="<?php echo esc_attr($it['nombre']); ?>" class="widefat">
                                <input type="number" name="opt_pre[<?php echo $gi; ?>][]" value="<?php echo $it['precio']; ?>" step="0.01">
                                <label><input type="checkbox" name="opt_stk[<?php echo $gi; ?>][<?php echo $oi; ?>]" value="yes" <?php checked($it['stock'],'yes');?>> Stock</label>
                                <button type="button" class="del-i" style="color:red; cursor:pointer; background:none; border:none;">&times;</button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="add-i button" data-gi="<?php echo $gi; ?>">+ Opción</button>
                </div>
            <?php endforeach; ?>
        </div>
        <button type="button" id="add-g" class="button button-large">+ Nuevo Grupo</button>
        <input type="submit" name="save_flexi" class="button button-primary button-large" value="Guardar Cambios">
    </form>
    <script>
        jQuery(document).ready(function($){
            $('#add-g').click(function(){
                var i = $('.mgp-grupo-box').length;
                $('#flexi-container').append('<div class="mgp-grupo-box"><input type="text" name="grupo_tit['+i+']" placeholder="Nuevo Grupo"> <div class="items-list"></div><button type="button" class="add-i button" data-gi="'+i+'">+ Opción</button></div>');
            });
            $(document).on('click', '.add-i', function(){
                var gi = $(this).data('gi'), oi = $(this).siblings('.items-list').find('.mgp-item-row').length;
                $(this).siblings('.items-list').append('<div class="mgp-item-row"><input type="text" name="opt_nom['+gi+'][]" placeholder="Nombre"> <input type="number" name="opt_pre['+gi+'][]" value="0.00" step="0.01"> <label><input type="checkbox" name="opt_stk['+gi+']['+oi+']" value="yes" checked> Stock</label> <button type="button" class="del-i">&times;</button></div>');
            });
            $(document).on('click', '.del-i', function(){ $(this).parent().remove(); });
        });
    </script>
    <?php
}

// 6. CARRITO
add_filter( 'woocommerce_add_cart_item_data', function( $cart_item_data, $product_id ) {
    if ( isset( $_POST['user_opt'] ) ) {
        $seleccionados = array_map( 'sanitize_text_field', $_POST['user_opt'] );
        $data = mgp_get_merged_data($product_id);
        $extra_p = 0;
        foreach ($seleccionados as $sel) {
            foreach ($data as $g) {
                foreach ($g['items'] as $it) {
                    if ($it['nombre'] == $sel) $extra_p += floatval($it['precio']);
                }
            }
        }
        $cart_item_data['mgp_extras'] = $seleccionados;
        $cart_item_data['mgp_price'] = $extra_p;
    }
    return $cart_item_data;
}, 10, 2);

add_action( 'woocommerce_before_calculate_totals', function( $cart ) {
    if ( is_admin() && ! defined( 'DOING_AJAX' ) ) return;
    foreach ( $cart->get_cart() as $item ) {
        if ( isset( $item['mgp_price'] ) ) $item['data']->set_price( $item['data']->get_price() + $item['mgp_price'] );
    }
}, 10, 1);

add_filter( 'woocommerce_get_item_data', function( $data, $cart_item ) {
    if ( isset( $cart_item['mgp_extras'] ) ) $data[] = ['name' => 'Opciones', 'value' => implode(', ', $cart_item['mgp_extras'])];
    return $data;
}, 10, 2);

add_action( 'woocommerce_checkout_create_order_line_item', function( $item, $cart_item_key, $values ) {
    if ( isset( $values['mgp_extras'] ) ) $item->add_meta_data( 'Opciones', implode(', ', $values['mgp_extras']) );
}, 10, 3);