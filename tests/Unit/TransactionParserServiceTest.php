<?php

namespace Tests\Unit;

use App\Models\Category;
use App\Services\AI\TransactionParserService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TransactionParserServiceTest extends TestCase
{
    private function sampleCategories(): Collection
    {
        $items = [
            ['id' => 1, 'name' => 'Makan & Minum', 'type' => 'expense'],
            ['id' => 2, 'name' => 'Transportasi', 'type' => 'expense'],
            ['id' => 7, 'name' => 'Lainnya', 'type' => 'expense'],
            ['id' => 8, 'name' => 'Gaji', 'type' => 'income'],
            ['id' => 11, 'name' => 'Lainnya', 'type' => 'income'],
        ];

        return collect($items)->map(function (array $row) {
            $category = new Category($row);
            $category->id = $row['id'];

            return $category;
        });
    }

    public function test_returns_not_configured_when_api_key_is_missing(): void
    {
        config(['services.gemini.api_key' => null]);

        $service = new TransactionParserService();
        $result = $service->parse('beli kopi 25rb', $this->sampleCategories());

        $this->assertFalse($result['ok']);
        $this->assertSame('not_configured', $result['reason']);
    }

    public function test_parses_multiple_transactions_and_normalizes_dates_and_categories(): void
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'services.gemini.model' => 'gemini-3.8-flash',
        ]);

        $yesterday = now()->subDay()->format('Y-m-d');
        $today = now()->format('Y-m-d');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'is_transaction' => true,
                                        'transactions' => [
                                            [
                                                'type' => 'income',
                                                'amount' => 5000000,
                                                'category' => 'Gaji',
                                                'description' => 'Gaji bulanan',
                                                'transaction_date' => $yesterday,
                                            ],
                                            [
                                                'type' => 'expense',
                                                'amount' => 25000,
                                                'category' => 'Makan',
                                                'description' => 'Beli kopi',
                                                'transaction_date' => 'bukan-tanggal',
                                            ],
                                            [
                                                'type' => 'expense',
                                                'amount' => 10000,
                                                'category' => 'Kategori Asing',
                                                'description' => 'Parkir',
                                                'transaction_date' => $today,
                                            ],
                                        ],
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
            ]),
        ]);

        $service = new TransactionParserService();
        $result = $service->parse('kemarin gajian 5jt, beli kopi 25rb, parkir 10rb', $this->sampleCategories());

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['is_transaction']);
        $this->assertCount(3, $result['items']);

        $this->assertSame('income', $result['items'][0]['type']);
        $this->assertSame(5000000, $result['items'][0]['amount']);
        $this->assertSame(8, $result['items'][0]['category_id']);
        $this->assertSame($yesterday, $result['items'][0]['transaction_date']);

        $this->assertSame('expense', $result['items'][1]['type']);
        $this->assertSame(1, $result['items'][1]['category_id']); // partial match "Makan" -> "Makan & Minum"
        $this->assertSame($today, $result['items'][1]['transaction_date']); // invalid date falls back to today

        $this->assertSame(7, $result['items'][2]['category_id']); // unknown category falls back to "Lainnya"
    }

    public function test_handles_non_transaction_message(): void
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'services.gemini.model' => 'gemini-3.8-flash',
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'is_transaction' => false,
                                        'reply_hint' => 'Halo! Kirim catatan pengeluaran atau pemasukan Anda.',
                                        'transactions' => [],
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
            ]),
        ]);

        $service = new TransactionParserService();
        $result = $service->parse('halo selamat malam', $this->sampleCategories());

        $this->assertTrue($result['ok']);
        $this->assertFalse($result['is_transaction']);
        $this->assertSame([], $result['items']);
        $this->assertSame('Halo! Kirim catatan pengeluaran atau pemasukan Anda.', $result['reply_hint']);
    }

    public function test_falls_back_to_next_model_when_primary_returns_503(): void
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'services.gemini.model' => 'gemini-2.5-flash',
            'services.gemini.fallback_models' => ['gemini-3.5-flash'],
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent' => Http::response([
                'error' => ['code' => 503, 'message' => 'High demand'],
            ], 503),
            'generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash:generateContent' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'is_transaction' => true,
                                        'transactions' => [
                                            [
                                                'type' => 'expense',
                                                'amount' => 15000,
                                                'category' => 'Makan & Minum',
                                                'description' => 'Es teh',
                                                'transaction_date' => now()->format('Y-m-d'),
                                            ],
                                        ],
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
            ]),
        ]);

        $service = new TransactionParserService();
        $result = $service->parse('es teh 15rb', $this->sampleCategories());

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['is_transaction']);
        $this->assertSame(15000, $result['items'][0]['amount']);
    }

    public function test_preserves_long_business_descriptions_beyond_255_chars(): void
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'services.gemini.model' => 'gemini-2.5-flash',
        ]);

        $longDesc = str_repeat('Pembelian bahan baku tepung terigu 10 sak dari Toko Makmur Jaya Nota #INV-2026-089 ', 5);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'is_transaction' => true,
                                        'transactions' => [
                                            [
                                                'type' => 'expense',
                                                'amount' => 1250000,
                                                'category' => 'Belanja',
                                                'description' => $longDesc,
                                                'transaction_date' => now()->format('Y-m-d'),
                                            ],
                                        ],
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
            ]),
        ]);

        $service = new TransactionParserService();
        $result = $service->parse($longDesc, $this->sampleCategories());

        $this->assertTrue($result['ok']);
        $this->assertGreaterThan(255, mb_strlen($result['items'][0]['description']));
    }

    public function test_detects_transaction_with_missing_amount(): void
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'services.gemini.model' => 'gemini-2.5-flash',
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'is_transaction' => true,
                                        'transactions' => [
                                            [
                                                'type' => 'expense',
                                                'amount' => 0,
                                                'category' => 'Belanja',
                                                'description' => 'Beli tepung terigu 10 sak di Toko Makmur',
                                                'transaction_date' => now()->format('Y-m-d'),
                                            ],
                                        ],
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
            ]),
        ]);

        $service = new TransactionParserService();
        $result = $service->parse('beli tepung terigu 10 sak di Toko Makmur', $this->sampleCategories());

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['is_transaction']);
        $this->assertTrue($result['has_missing_amount']);
        $this->assertSame(0, $result['items'][0]['amount']);
        $this->assertTrue($result['items'][0]['needs_amount']);
    }

    public function test_extracts_standalone_indonesian_amounts(): void
    {
        $service = new TransactionParserService();

        $this->assertSame(250000, $service->extractStandaloneAmount('250rb'));
        $this->assertSame(1250000, $service->extractStandaloneAmount('Rp 1.250.000'));
        $this->assertSame(1500000, $service->extractStandaloneAmount('harganya 1,5jt'));
        $this->assertSame(50000, $service->extractStandaloneAmount('total 50k'));
        $this->assertNull($service->extractStandaloneAmount('beli bensin 50rb kemarin'));
    }
}
