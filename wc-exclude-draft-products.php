<?php
/**
 * Plugin Name: WooCommerce Exclude Draft Products
 * Plugin URI:  https://github.com/dsantosinfo/wc-exclude-draft-products
 * Description: Adiciona botão para excluir em lote todos os produtos em rascunho e suas imagens associadas.
 * Version:     1.0.0
 * Author:      DSantos Info
 * License:     GPL v2 or later
 * Requires PHP: 7.4
 * Requires at least: 5.9
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Prevent direct access
}

/**
 * Define a constante do caminho do plugin
 */
define( 'WC_EXCLUDE_DRAFT_PRODUCTS_PATH', plugin_dir_path( __FILE__ ) );
define( 'WC_EXCLUDE_DRAFT_PRODUCTS_VERSION', '3.0.0' );

/**
 * Opções do plugin
 */
function wc_exclude_draft_products_get_options() {
    return get_option(
        'wc_exclude_draft_products_options',
        array(
            'delete_permanently' => true, // Por padrão exclui permanentemente
            'batch_size'         => 20,   // Tamanho do lote para processamento
            'log_deletions'      => true, // Habilitar logging
        )
    );
}

/**
 * Salva opções do plugin
 */
function wc_exclude_draft_products_save_options( $options ) {
    update_option( 'wc_exclude_draft_products_options', $options );
}

/**
 * Enqueue scripts no admin
 */
function wc_exclude_draft_products_enqueue_scripts() {
    global $pagenow, $typenow;

    if ( $pagenow !== 'edit.php' || $typenow !== 'product' ) {
        return;
    }

    wp_enqueue_script(
        'wc-exclude-draft-products',
        plugins_url( 'wc-exclude-draft-products.js', __FILE__ ),
        array( 'jquery' ),
        WC_EXCLUDE_DRAFT_PRODUCTS_VERSION,
        true
    );

    wp_localize_script(
        'wc-exclude-draft-products',
        'wcExcludeDraftProducts',
        array(
            'ajax_url'   => admin_url( 'admin-ajax.php' ),
            'nonce'      => wp_create_nonce( 'wc_exclude_draft_products_nonce' ),
            'batch_size' => wc_exclude_draft_products_get_options()['batch_size'],
            'i18n'       => array(
                'confirm_delete' => sprintf(
                    'Tem certeza que deseja excluir %d produto(s) em rascunho e todas as imagens associadas? Esta ação é irreversível.',
                    wc_exclude_draft_products_get_count()
                ),
                'processing'     => 'Processando exclusão em lotes... (%d/%d)',
                'completed'      => 'Exclusão concluída! %d produto(s) e %d imagem(ns) removidos.',
                'error'          => 'Erro ao processar exclusão. Tente novamente.',
                'batch_progress' => 'Processando lote %d de %d...',
            ),
        )
    );
}
add_action( 'admin_enqueue_scripts', 'wc_exclude_draft_products_enqueue_scripts' );

/**
 * Adiciona botão "Excluir Rascunhos" acima da lista de produtos no admin
 * Usando hook mais específico load-edit.php
 */
function wc_exclude_draft_products_admin_init() {
    global $pagenow, $typenow;

    if ( $pagenow !== 'edit.php' || $typenow !== 'product' ) {
        return;
    }

    // Adiciona o botão no header da tabela
    add_action( 'manage_posts_extra_tablenav', 'wc_exclude_draft_products_render_button' );
}
add_action( 'load-edit.php', 'wc_exclude_draft_products_admin_init' );

/**
 * Renderiza o botão de exclusão no header da tabela
 */
function wc_exclude_draft_products_render_button( $which ) {
    global $pagenow, $typenow;

    // Só mostra no topo (top) e na página correta
    if ( $which !== 'top' || $pagenow !== 'edit.php' || $typenow !== 'product' ) {
        return;
    }

    $draft_count = wc_exclude_draft_products_get_count();
    if ( $draft_count === 0 ) {
        return;
    }

    $nonce = wp_create_nonce( 'wc_exclude_draft_products_nonce' );
    ?>
    <div class="alignleft" style="margin: 2px 0 0 8px;">
        <button
            type="button"
            id="wc-exclude-draft-products-btn"
            class="button button-primary"
            style="background: #d63638; border-color: #b32d2e;"
            data-count="<?php echo intval( $draft_count ); ?>"
            data-nonce="<?php echo esc_attr( $nonce ); ?>"
        >
            <span class="dashicons dashicons-trash" style="margin-top: 3px;"></span>
            <?php echo sprintf( 'Excluir %d Rascunho(s)', intval( $draft_count ) ); ?>
        </button>
        <span id="wc-exclude-draft-products-status" style="margin-left: 8px; color: #666;"></span>
    </div>
    <?php
}

/**
 * Retorna a quantidade de produtos em rascunho
 */
function wc_exclude_draft_products_get_count() {
    $count = wp_count_posts( 'product' );
    return isset( $count->draft ) ? intval( $count->draft ) : 0;
}

/**
 * AJAX Handler - Inicia o processamento em lotes
 */
function wc_exclude_draft_products_ajax_start() {
    // Verifica nonce
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'wc_exclude_draft_products_nonce' ) ) {
        wp_send_json_error( array( 'message' => 'Falha na verificação de segurança.' ) );
    }

    // Verifica permissões
    if ( ! current_user_can( 'delete_products' ) ) {
        wp_send_json_error( array( 'message' => 'Você não tem permissão para excluir produtos.' ) );
    }

    // Verifica opções
    $options       = wc_exclude_draft_products_get_options();
    $batch_size    = isset( $options['batch_size'] ) ? intval( $options['batch_size'] ) : 20;
    $delete_forever = isset( $options['delete_permanently'] ) ? (bool) $options['delete_permanently'] : true;

    // Obtém IDs dos produtos em rascunho
    $draft_products = get_posts( array(
        'post_type'      => 'product',
        'post_status'    => 'draft',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'orderby'        => 'ID',
        'order'          => 'ASC',
    ) );

    if ( empty( $draft_products ) ) {
        wp_send_json_success( array(
            'message'      => 'Nenhum produto em rascunho encontrado.',
            'total'        => 0,
            'deleted'      => 0,
            'images_rm'    => 0,
            'completed'    => true,
        ) );
    }

    // Armazena IDs na sessão para processamento em lotes
    set_transient(
        'wc_exclude_draft_products_batch_' . get_current_user_id(),
        array(
            'ids'       => $draft_products,
            'total'     => count( $draft_products ),
            'deleted'   => 0,
            'images_rm' => 0,
            'offset'    => 0,
            'delete_forever' => $delete_forever,
        ),
        HOUR_IN_SECONDS
    );

    wp_send_json_success( array(
        'message'   => 'Processamento iniciado.',
        'total'     => count( $draft_products ),
        'batch_size' => $batch_size,
        'completed' => false,
    ) );
}
add_action( 'wp_ajax_wc_exclude_draft_products_start', 'wc_exclude_draft_products_ajax_start' );

/**
 * AJAX Handler - Processa um lote
 */
function wc_exclude_draft_products_ajax_batch() {
    // Verifica nonce
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'wc_exclude_draft_products_nonce' ) ) {
        wp_send_json_error( array( 'message' => 'Falha na verificação de segurança.' ) );
    }

    // Verifica permissões
    if ( ! current_user_can( 'delete_products' ) ) {
        wp_send_json_error( array( 'message' => 'Você não tem permissão para excluir produtos.' ) );
    }

    // Recupera dados do batch
    $batch_data = get_transient( 'wc_exclude_draft_products_batch_' . get_current_user_id() );
    if ( ! $batch_data || empty( $batch_data['ids'] ) ) {
        wp_send_json_error( array( 'message' => 'Dados do lote expirados ou inválidos.' ) );
    }

    $options        = wc_exclude_draft_products_get_options();
    $batch_size     = isset( $options['batch_size'] ) ? intval( $options['batch_size'] ) : 20;
    $delete_forever = $batch_data['delete_forever'];
    $offset         = $batch_data['offset'];
    $ids            = $batch_data['ids'];
    $deleted        = $batch_data['deleted'];
    $images_rm      = $batch_data['images_rm'];
    $total          = $batch_data['total'];

    // Calcula o range deste lote
    $batch_ids = array_slice( $ids, $offset, $batch_size );
    $log_entries = array();

    foreach ( $batch_ids as $product_id ) {
        // Coleta imagens associadas (galeria e thumbnail)
        $product   = wc_get_product( $product_id );
        $image_ids = array();

        if ( $product ) {
            // Imagem destaque
            $thumb_id = $product->get_image_id( 'edit' );
            if ( $thumb_id ) {
                $image_ids[] = $thumb_id;
            }
            // Galeria
            $gallery_ids = $product->get_gallery_image_ids( 'edit' );
            if ( $gallery_ids ) {
                $image_ids = array_merge( $image_ids, $gallery_ids );
            }
        }

        // Exclui o produto
        if ( $delete_forever ) {
            wp_delete_post( $product_id, true ); // Exclusão permanente
        } else {
            wp_trash_post( $product_id ); // Envia para lixeira
        }
        $deleted++;

        // Log entry
        $log_entries[] = array(
            'product_id' => $product_id,
            'product_title' => $product ? $product->get_name() : 'Desconhecido',
            'action' => $delete_forever ? 'deleted' : 'trashed',
            'images_removed' => 0,
        );

        // Exclui imagens órfãs
        $images_removed_for_product = 0;
        foreach ( $image_ids as $image_id ) {
            if ( wc_exclude_draft_products_is_image_orphaned( $image_id ) ) {
                wp_delete_attachment( $image_id, true );
                $images_rm++;
                $images_removed_for_product++;
            }
        }
        $log_entries[ count( $log_entries ) - 1 ]['images_removed'] = $images_removed_for_product;
    }

    // Atualiza offset e stats
    $offset += $batch_size;

    // Verifica se completou
    $completed = $offset >= $total;

    // Atualiza transient
    if ( ! $completed ) {
        set_transient(
            'wc_exclude_draft_products_batch_' . get_current_user_id(),
            array(
                'ids'            => $ids,
                'total'          => $total,
                'deleted'        => $deleted,
                'images_rm'      => $images_rm,
                'offset'         => $offset,
                'delete_forever' => $delete_forever,
            ),
            HOUR_IN_SECONDS
        );
    } else {
        // Limpa transient ao finalizar
        delete_transient( 'wc_exclude_draft_products_batch_' . get_current_user_id() );

        // Logging final
        if ( isset( $options['log_deletions'] ) && $options['log_deletions'] ) {
            wc_exclude_draft_products_log_deletion( $deleted, $images_rm, $log_entries, $delete_forever );
        }

        // Aciona ação customizada após exclusão
        do_action( 'wc_exclude_draft_products_after_delete', $deleted, $images_rm, $log_entries );
    }

    wp_send_json_success( array(
        'message'    => sprintf(
            'Processando lote %d de %d...',
            ceil( $offset / $batch_size ),
            ceil( $total / $batch_size )
        ),
        'deleted'    => $deleted,
        'images_rm'  => $images_rm,
        'offset'     => $offset,
        'total'      => $total,
        'completed'  => $completed,
    ) );
}
add_action( 'wp_ajax_wc_exclude_draft_products_batch', 'wc_exclude_draft_products_ajax_batch' );

/**
 * Verifica se uma imagem está sendo usada por outros produtos
 * Melhorada para verificar todos os usos da imagem
 */
function wc_exclude_draft_products_is_image_orphaned( $image_id ) {
    global $wpdb;

    // Verifica se a imagem é thumbnail de algum produto
    $thumbnail_usage = $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->postmeta}
        WHERE meta_key = '_thumbnail_id'
        AND meta_value = %d
        AND post_id IN (
            SELECT ID FROM {$wpdb->posts}
            WHERE post_type = 'product'
            AND post_status != 'trash'
        )",
        $image_id
    ) );

    if ( $thumbnail_usage > 0 ) {
        return false; // Imagem está sendo usada como thumbnail
    }

    // Verifica se a imagem está na galeria de algum produto
    $gallery_usage = $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->postmeta}
        WHERE meta_key = '_product_image_gallery'
        AND meta_value LIKE %s
        AND post_id IN (
            SELECT ID FROM {$wpdb->posts}
            WHERE post_type = 'product'
            AND post_status != 'trash'
        )",
        '%' . $wpdb->esc_like( $image_id ) . '%'
    ) );

    if ( $gallery_usage > 0 ) {
        // Verificação mais precisa: verifica se o ID está realmente na lista
        $gallery_rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->postmeta}
            WHERE meta_key = '_product_image_gallery'
            AND post_id IN (
                SELECT ID FROM {$wpdb->posts}
                WHERE post_type = 'product'
                AND post_status != 'trash'
            )",
            $image_id
        ) );

        foreach ( $gallery_rows as $row ) {
            $gallery_ids = array_map( 'intval', explode( ',', $row->meta_value ) );
            if ( in_array( $image_id, $gallery_ids, true ) ) {
                return false; // Imagem está sendo usada na galeria
            }
        }
    }

    // Verifica se é usada em conteúdo (posts/páginas)
    $content_usage = $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->posts}
        WHERE post_type IN ('post', 'page')
        AND post_status != 'trash'
        AND (post_content LIKE %s OR post_content LIKE %s)",
        '%wp-image-' . $image_id . '%',
        '%attachment_' . $image_id . '%'
    ) );

    if ( $content_usage > 0 ) {
        return false; // Imagem está sendo usada em conteúdo
    }

    // Se chegou aqui, a imagem está órfã
    return true;
}

/**
 * Log de exclusões para auditoria
 */
function wc_exclude_draft_products_log_deletion( $deleted_count, $images_count, $log_entries = array(), $permanent = true ) {
    $log_message = sprintf(
        '[WC Exclude Draft Products] %s: %d produto(s), %d imagem(ns). Detalhes: %s',
        $permanent ? 'Exclusão permanente' : 'Enviado para lixeira',
        $deleted_count,
        $images_count,
        wp_json_encode( $log_entries )
    );

    // Usa error_log padrão do WordPress
    error_log( $log_message );

    // Também salva em option para fácil acesso no admin
    $logs = get_option( 'wc_exclude_draft_products_logs', array() );
    $logs[] = array(
        'timestamp'  => current_time( 'mysql' ),
        'user_id'    => get_current_user_id(),
        'deleted'    => $deleted_count,
        'images_rm'  => $images_count,
        'permanent'  => $permanent,
        'entries'    => $log_entries,
    );

    // Mantém apenas os últimos 50 logs
    if ( count( $logs ) > 50 ) {
        $logs = array_slice( $logs, -50 );
    }

    update_option( 'wc_exclude_draft_products_logs', $logs );
}

/**
 * Exibe mensagens de feedback
 */
function wc_exclude_draft_products_admin_messages() {
    // Mensagens de sucesso via AJAX são exibidas pelo JS
    if ( isset( $_GET['wc_deleted'] ) ) {
        $deleted = intval( $_GET['wc_deleted'] );
        $images  = isset( $_GET['wc_images_rm'] ) ? intval( $_GET['wc_images_rm'] ) : 0;
        echo '<div class="notice notice-success is-dismissible"><p>';
        printf(
            '%d produto(s) em rascunho excluído(s) com sucesso. %d imagem(ns) associada(s) removida(s).',
            $deleted,
            $images
        );
        echo '</p></div>';
    }

    if ( isset( $_GET['wc_no_drafts'] ) ) {
        echo '<div class="notice notice-info is-dismissible"><p>Nenhum produto em rascunho encontrado para excluir.</p></div>';
    }
}
add_action( 'admin_notices', 'wc_exclude_draft_products_admin_messages' );

/**
 * Adiciona página de configurações do plugin
 */
function wc_exclude_draft_products_settings_menu() {
    add_submenu_page(
        'edit.php?post_type=product',
        'Excluir Rascunhos - Configurações',
        'Excluir Rascunhos',
        'delete_products',
        'wc-exclude-draft-products',
        'wc_exclude_draft_products_settings_page'
    );
}
add_action( 'admin_menu', 'wc_exclude_draft_products_settings_menu' );

/**
 * Renderiza página de configurações
 */
function wc_exclude_draft_products_settings_page() {
    if ( ! current_user_can( 'delete_products' ) ) {
        return;
    }

    // Salva configurações se POST
    if ( isset( $_POST['wc_exclude_draft_products_save'] ) && check_admin_referer( 'wc_exclude_draft_products_settings' ) ) {
        $options = array(
            'delete_permanently' => isset( $_POST['delete_permanently'] ) ? true : false,
            'batch_size'         => isset( $_POST['batch_size'] ) ? max( 5, min( 100, intval( $_POST['batch_size'] ) ) ) : 20,
            'log_deletions'      => isset( $_POST['log_deletions'] ) ? true : false,
        );
        wc_exclude_draft_products_save_options( $options );
        echo '<div class="notice notice-success is-dismissible"><p>Configurações salvas com sucesso.</p></div>';
    }

    $options = wc_exclude_draft_products_get_options();
    $logs    = get_option( 'wc_exclude_draft_products_logs', array() );
    ?>
    <div class="wrap">
        <h1>Excluir Rascunhos - Configurações</h1>

        <form method="post">
            <?php wp_nonce_field( 'wc_exclude_draft_products_settings' ); ?>
            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="delete_permanently">Exclusão permanente</label>
                    </th>
                    <td>
                        <label>
                            <input
                                type="checkbox"
                                id="delete_permanently"
                                name="delete_permanently"
                                value="1"
                                <?php checked( $options['delete_permanently'] ); ?>
                            />
                            Excluir permanentemente (não envia para lixeira)
                        </label>
                        <p class="description">Se desmarcado, os produtos serão enviados para a lixeira ao invés de exclusão permanente.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="batch_size">Tamanho do lote</label>
                    </th>
                    <td>
                        <input
                            type="number"
                            id="batch_size"
                            name="batch_size"
                            value="<?php echo esc_attr( $options['batch_size'] ); ?>"
                            min="5"
                            max="100"
                            class="small-text"
                        />
                        <p class="description">Quantidade de produtos processados por vez. Reduza se houver timeout.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="log_deletions">Habilitar logging</label>
                    </th>
                    <td>
                        <label>
                            <input
                                type="checkbox"
                                id="log_deletions"
                                name="log_deletions"
                                value="1"
                                <?php checked( $options['log_deletions'] ); ?>
                            />
                            Registrar log de exclusões
                        </label>
                        <p class="description">Salva detalhes das exclusões para auditoria.</p>
                    </td>
                </tr>
            </table>
            <p class="submit">
                <input
                    type="submit"
                    name="wc_exclude_draft_products_save"
                    class="button button-primary"
                    value="Salvar Configurações"
                />
            </p>
        </form>

        <hr>

        <h2>Logs de Exclusão</h2>
        <?php if ( empty( $logs ) ) : ?>
            <p>Nenhum log registrado.</p>
        <?php else : ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th>Data/Hora</th>
                        <th>Usuário</th>
                        <th>Produtos Excluídos</th>
                        <th>Imagens Removidas</th>
                        <th>Tipo</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( array_reverse( $logs ) as $log ) : ?>
                    <tr>
                        <td><?php echo esc_html( $log['timestamp'] ); ?></td>
                        <td>
                            <?php
                            $user = get_user_by( 'ID', $log['user_id'] );
                            echo $user ? esc_html( $user->display_name ) : 'Desconhecido';
                            ?>
                        </td>
                        <td><?php echo intval( $log['deleted'] ); ?></td>
                        <td><?php echo intval( $log['images_rm'] ); ?></td>
                        <td><?php echo $log['permanent'] ? 'Exclusão permanente' : 'Lixeira'; ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Ação customizada após exclusão (disparada quando completa)
 *
 * @param int   $deleted     Quantidade de produtos excluídos
 * @param int   $images_rm   Quantidade de imagens removidas
 * @param array $log_entries Log entries detalhados
 */
function wc_exclude_draft_products_after_delete_example( $deleted, $images_rm, $log_entries ) {
    // Exemplo: Notificar administrador por email
    // Descomente e ajuste conforme necessário
    /*
    $to      = get_option( 'admin_email' );
    $subject = 'WC Draft Products Cleanup Complete';
    $message = sprintf(
        "Limpeza concluída:\n%d produtos excluídos\n%d imagens removidas\n\nDetalhes:\n%s",
        $deleted,
        $images_rm,
        wp_json_encode( $log_entries, JSON_PRETTY_PRINT )
    );
    wp_mail( $to, $subject, $message );
    */
}
add_action( 'wc_exclude_draft_products_after_delete', 'wc_exclude_draft_products_after_delete_example', 10, 3 );
