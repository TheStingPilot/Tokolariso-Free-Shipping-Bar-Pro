<?php
/**
 * Standalone pro-rata shipping VAT calculation test.
 *
 * Run locally:
 * php tests/pro-rata-shipping-vat-test.php
 */

function fsb_test_calculate_pro_rata_shipping_breakdown(
    float $shipping_net_reference,
    float $reference_tax_percent,
    array $lines
): array {

    $shipping_gross =
        $shipping_net_reference
        *
        (
            1
            +
            (
                $reference_tax_percent
                /
                100
            )
        );

    $subtotal =
        array_sum(
            array_map(
                static fn($line) => (float) $line['net'],
                $lines
            )
        );

    $result = [
        'shipping_gross' => $shipping_gross,
        'shipping_net' => 0.0,
        'shipping_tax' => 0.0,
        'buckets' => [],
    ];

    foreach(
        $lines as $line
    ){
        $line_net =
            (float) $line['net'];

        $tax_percent =
            (float) $line['tax_percent'];

        $bucket =
            (string) $tax_percent;

        $allocated_gross =
            $shipping_gross
            *
            (
                $line_net
                /
                $subtotal
            );

        if(
            $tax_percent <= 0
        ){
            $allocated_net = $allocated_gross;
            $allocated_tax = 0.0;
        }else{
            $allocated_net =
                $allocated_gross
                /
                (
                    1
                    +
                    (
                        $tax_percent
                        /
                        100
                    )
                );

            $allocated_tax =
                $allocated_gross
                -
                $allocated_net;
        } // END if

        if(
            !isset($result['buckets'][$bucket])
        ){
            $result['buckets'][$bucket] = [
                'goods_net' => 0.0,
                'shipping_net' => 0.0,
                'shipping_tax' => 0.0,
                'shipping_gross' => 0.0,
            ];
        } // END if

        $result['buckets'][$bucket]['goods_net'] += $line_net;
        $result['buckets'][$bucket]['shipping_net'] += $allocated_net;
        $result['buckets'][$bucket]['shipping_tax'] += $allocated_tax;
        $result['buckets'][$bucket]['shipping_gross'] += $allocated_gross;

        $result['shipping_net'] += $allocated_net;
        $result['shipping_tax'] += $allocated_tax;
    } // END foreach

    $result['shipping_gross'] =
        round($result['shipping_gross'], 2);

    foreach(
        $result['buckets'] as $bucket => $values
    ){
        $result['buckets'][$bucket]['shipping_tax'] =
            round($values['shipping_tax'], 2);
    } // END foreach

    $result['shipping_tax'] =
        array_sum(
            array_map(
                static fn($bucket) => (float) $bucket['shipping_tax'],
                $result['buckets']
            )
        );

    $result['shipping_net'] =
        round(
            $result['shipping_gross'] - $result['shipping_tax'],
            2
        );

    return $result;
} // END function fsb_test_calculate_pro_rata_shipping_breakdown()

$scenarios = [
    'giftcard_100_product_2_75' => [
        'lines' => [
            [
                'label' => 'Toko Lariso Cadeaubon',
                'net' => 100.00,
                'tax_percent' => 0.0,
            ],
            [
                'label' => 'Nutrisari Kelapa muda (10x 11 gr)',
                'net' => 2.52293578,
                'tax_percent' => 9.0,
            ],
        ],
        'expected_shipping' => [
            'gross' => 6.95,
            'net' => 6.94,
            'tax' => 0.01,
        ],
    ],
    'giftcard_50_products_12_37' => [
        'lines' => [
            [
                'label' => 'Toko Lariso Cadeaubon',
                'net' => 50.00,
                'tax_percent' => 0.0,
            ],
            [
                'label' => 'Nutrisari Kelapa muda (10x 11 gr) x 6',
                'net' => 11.35321101,
                'tax_percent' => 9.0,
            ],
        ],
        'expected_shipping' => [
            'gross' => 6.95,
            'net' => 6.84,
            'tax' => 0.11,
        ],
    ],
];

$results = [];
$passed = true;

foreach(
    $scenarios as $name => $scenario
){
    $calculation =
        fsb_test_calculate_pro_rata_shipping_breakdown(
            6.376146789,
            9.0,
            $scenario['lines']
        );

    $rounded = [
        'shipping_gross' => round($calculation['shipping_gross'], 2),
        'shipping_net' => round($calculation['shipping_net'], 2),
        'shipping_tax' => round($calculation['shipping_tax'], 2),
    ];

    $expected = [
        'shipping_gross' => $scenario['expected_shipping']['gross'],
        'shipping_net' => $scenario['expected_shipping']['net'],
        'shipping_tax' => $scenario['expected_shipping']['tax'],
    ];

    $scenario_passed =
        $rounded === $expected;

    $passed =
        $passed
        &&
        $scenario_passed;

    $results[$name] = [
        'passed' => $scenario_passed,
        'rounded' => $rounded,
        'expected' => $expected,
        'raw' => $calculation,
    ];
} // END foreach

echo json_encode(
    [
        'passed' => $passed,
        'scenarios' => $results,
    ],
    JSON_PRETTY_PRINT
    |
    JSON_UNESCAPED_SLASHES
) . PHP_EOL;

exit($passed ? 0 : 1);
