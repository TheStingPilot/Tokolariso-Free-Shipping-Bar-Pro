<?php
function free_shipment_progressbar_get_current_language(){

    if(
        has_filter('wpml_current_language')
    ){
        $language =
            apply_filters(
                'wpml_current_language',
                null
            );

        if(
            $language
        ){
            return $language;
        } // END if
    } // END if

    return free_shipment_progressbar_get_source_language();
} // END function free_shipment_progressbar_get_current_language()

function free_shipment_progressbar_get_source_language(){

    $language =
        get_option(
            'free_shipment_progressbar_wpml_source_language',
            'en'
        );

    $language =
        apply_filters(
            'free_shipment_progressbar_wpml_source_language',
            $language
        );

    return $language ? $language : 'en';
} // END function free_shipment_progressbar_get_source_language()

function free_shipment_progressbar_get_carousel_interval_seconds(){

    $interval =
        absint(
            get_option(
                'free_shipment_progressbar_carousel_interval',
                30
            )
        );

    if(
        $interval <= 0
    ){
        return 0;
    } // END if

    return min(
        300,
        max(
            5,
            $interval
        )
    );
} // END function free_shipment_progressbar_get_carousel_interval_seconds()

function free_shipment_progressbar_translate_object_id(
    $id,
    $type,
    $language
){

    if(
        has_filter('wpml_object_id')
    ){
        $translated =
            apply_filters(
                'wpml_object_id',
                $id,
                $type,
                true,
                $language
            );

        if(
            $translated
        ){
            return (int) $translated;
        } // END if
    } // END if

    return (int) $id;
} // END function free_shipment_progressbar_translate_object_id()

