/**
 * WC Exclude Draft Products - Admin Script
 * Processa exclusão em lotes via AJAX
 */
(function( $ ) {
    'use strict';

    let currentBatch = 0;
    let totalBatches = 0;
    let totalDeleted = 0;
    let totalImagesRemoved = 0;
    let totalItems = 0;
    let isProcessing = false;

    /**
     * Inicia o processamento em lotes
     */
    function startBatchDelete() {
        if ( isProcessing ) {
            return;
        }

        isProcessing = true;
        currentBatch = 0;
        totalDeleted = 0;
        totalImagesRemoved = 0;

        $.ajax({
            url: wcExcludeDraftProducts.ajax_url,
            type: 'POST',
            data: {
                action: 'wc_exclude_draft_products_start',
                nonce: wcExcludeDraftProducts.nonce
            },
            success: function( response ) {
                if ( response.success ) {
                    if ( response.data.completed ) {
                        // Não há produtos para excluir
                        showStatus( response.data.message, 'info' );
                        isProcessing = false;
                        return;
                    }

                    totalItems = response.data.total;
                    totalBatches = Math.ceil( totalItems / response.data.batch_size );

                    showStatus(
                        wcExcludeDraftProducts.i18n.batch_progress.replace( '%d', 0 ).replace( '%d', totalBatches ),
                        'processing'
                    );

                    processNextBatch();
                } else {
                    showError( response.data.message );
                    isProcessing = false;
                }
            },
            error: function() {
                showError( wcExcludeDraftProducts.i18n.error );
                isProcessing = false;
            }
        });
    }

    /**
     * Processa o próximo lote
     */
    function processNextBatch() {
        currentBatch++;

        showStatus(
            wcExcludeDraftProducts.i18n.batch_progress.replace( '%d', currentBatch ).replace( '%d', totalBatches ),
            'processing'
        );

        $.ajax({
            url: wcExcludeDraftProducts.ajax_url,
            type: 'POST',
            data: {
                action: 'wc_exclude_draft_products_batch',
                nonce: wcExcludeDraftProducts.nonce
            },
            success: function( response ) {
                if ( response.success ) {
                    totalDeleted = response.data.deleted || totalDeleted;
                    totalImagesRemoved = response.data.images_rm || totalImagesRemoved;

                    if ( response.data.completed ) {
                        // Processamento concluído
                        showStatus(
                            wcExcludeDraftProducts.i18n.completed
                                .replace( '%d', totalDeleted )
                                .replace( '%d', totalImagesRemoved ),
                            'success'
                        );
                        isProcessing = false;

                        // Recarrega a página após 2 segundos para atualizar a lista
                        setTimeout( function() {
                            window.location.reload();
                        }, 2000 );
                    } else {
                        // Processa próximo lote
                        processNextBatch();
                    }
                } else {
                    showError( response.data.message );
                    isProcessing = false;
                }
            },
            error: function() {
                showError( wcExcludeDraftProducts.i18n.error );
                isProcessing = false;
            }
        });
    }

    /**
     * Exibe mensagem de status
     */
    function showStatus( message, type ) {
        let $status = $( '#wc-exclude-draft-products-status' );
        $status.text( message );

        if ( type === 'success' ) {
            $status.css( 'color', '#46b450' );
        } else if ( type === 'error' ) {
            $status.css( 'color', '#dc3232' );
        } else {
            $status.css( 'color', '#666' );
        }
    }

    /**
     * Exibe mensagem de erro
     */
    function showError( message ) {
        showStatus( 'Erro: ' + message, 'error' );

        // Também exibe notice do WordPress
        const noticeHtml = '<div class="notice notice-error is-dismissible"><p>' + message + '</p></div>';
        $( '.wrap h1' ).after( noticeHtml );
    }

    /**
     * Inicialização
     */
    $( document ).ready( function() {
        $( '#wc-exclude-draft-products-btn' ).on( 'click', function( e ) {
            e.preventDefault();

            const count = parseInt( $( this ).data( 'count' ), 10 );
            const confirmMsg = wcExcludeDraftProducts.i18n.confirm_delete.replace( '%d', count );

            if ( confirm( confirmMsg ) ) {
                $( this ).prop( 'disabled', true ).css( 'opacity', '0.5' );
                startBatchDelete();
            }
        });
    });

})( jQuery );
