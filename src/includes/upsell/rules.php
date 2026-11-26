<?php
function free_shipment_progressbar_default_upsell_rules(){

    return [
        [
            'enabled' => true,
            'priority' => 100,
            'source_categories' => [59],
            'target_categories' => [1880,35,30,32,3480,3477],
            'source_products' => [],
            'target_products' => [],
        ],
        [
            'enabled' => true,
            'priority' => 90,
            'source_categories' => [32],
            'target_categories' => [34,35,30],
            'source_products' => [],
            'target_products' => [],
        ],
        [
            'enabled' => true,
            'priority' => 80,
            'source_categories' => [204],
            'target_categories' => [172],
            'source_products' => [],
            'target_products' => [],
        ],
        [
            'enabled' => true,
            'priority' => 70,
            'source_categories' => [208],
            'target_categories' => [34],
            'source_products' => [],
            'target_products' => [],
        ],
        [
            'enabled' => true,
            'priority' => 60,
            'source_categories' => [172],
            'target_categories' => [3480],
            'source_products' => [],
            'target_products' => [],
        ],
        [
            'enabled' => true,
            'priority' => 50,
            'source_categories' => [157],
            'target_categories' => [21,224,2019,19,177,1857],
            'source_products' => [],
            'target_products' => [],
        ],
        [
            'enabled' => true,
            'priority' => 40,
            'source_categories' => [3478],
            'target_categories' => [3477,3479,3480],
            'source_products' => [],
            'target_products' => [],
        ],
    ];
} // END function free_shipment_progressbar_default_upsell_rules()

function free_shipment_progressbar_parse_ids(
    $value
){

    if(
        is_array($value)
    ){
        $parts = $value;
    }else{
        $parts = preg_split(
            '/[\s,;|]+/',
            (string) $value
        );
    } // END if

    $ids = [];

    foreach(
        $parts as $part
    ){
        $id = absint($part);

        if(
            $id > 0
        ){
            $ids[] = $id;
        } // END if
    } // END foreach

    return array_values(array_unique($ids));
} // END function free_shipment_progressbar_parse_ids()

function free_shipment_progressbar_normalize_upsell_rules(
    $rules
){

    if(
        !is_array($rules)
    ){
        return [];
    } // END if

    $normalized = [];

    foreach(
        $rules as $rule
    ){
        if(
            !is_array($rule)
        ){
            continue;
        } // END if

        $normalized_rule = [
            'enabled' => !isset($rule['enabled']) || (bool) $rule['enabled'],
            'priority' => isset($rule['priority']) ? (int) $rule['priority'] : 0,
            'source_categories' => free_shipment_progressbar_parse_ids($rule['source_categories'] ?? []),
            'target_categories' => free_shipment_progressbar_parse_ids($rule['target_categories'] ?? []),
            'source_products' => free_shipment_progressbar_parse_ids($rule['source_products'] ?? []),
            'target_products' => free_shipment_progressbar_parse_ids($rule['target_products'] ?? []),
        ];

        if(
            free_shipment_progressbar_is_removed_default_rule($normalized_rule)
        ){
            continue;
        } // END if

        $normalized[] =
            $normalized_rule;
    } // END foreach

    usort(
        $normalized,
        function($a, $b){
            return ($b['priority'] <=> $a['priority']);
        }
    );

    return $normalized;
} // END function free_shipment_progressbar_normalize_upsell_rules()

function free_shipment_progressbar_is_removed_default_rule(
    $rule
){

    if(
        !empty($rule['source_products'])
        ||
        !empty($rule['target_products'])
    ){
        return false;
    } // END if

    $source_categories =
        array_values(
            array_map(
                'absint',
                $rule['source_categories'] ?? []
            )
        );

    $target_categories =
        array_values(
            array_map(
                'absint',
                $rule['target_categories'] ?? []
            )
        );

    sort($source_categories);
    sort($target_categories);

    return (
        empty($source_categories)
        &&
        $target_categories === [38]
    )
    ||
    (
        $source_categories === [38]
        &&
        empty($target_categories)
    );
} // END function free_shipment_progressbar_is_removed_default_rule()

function free_shipment_progressbar_make_default_rules_bidirectional(
    $rules
){

    $extra_rules = [];

    foreach(
        $rules as $rule
    ){
        foreach(
            $rule['source_categories'] ?? [] as $source_category
        ){
            foreach(
                $rule['target_categories'] ?? [] as $target_category
            ){
                $extra_rules[] = [
                    'enabled' => true,
                    'priority' => max(1, ((int) ($rule['priority'] ?? 0)) - 1),
                    'source_categories' => [$target_category],
                    'target_categories' => [$source_category],
                    'source_products' => [],
                    'target_products' => [],
                ];
            } // END foreach
        } // END foreach
    } // END foreach

    return array_merge(
        $rules,
        $extra_rules
    );
} // END function free_shipment_progressbar_make_default_rules_bidirectional()

function free_shipment_progressbar_get_upsell_rules(){

    $rules =
        get_option(
            'free_shipment_progressbar_upsell_rules',
            null
        );

    if(
        empty($rules)
        || !is_array($rules)
    ){
        $rules =
            free_shipment_progressbar_make_default_rules_bidirectional(
                free_shipment_progressbar_default_upsell_rules()
            );
    } // END if

    return free_shipment_progressbar_normalize_upsell_rules($rules);
} // END function free_shipment_progressbar_get_upsell_rules()

