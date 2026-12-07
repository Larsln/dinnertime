<?php

namespace App\Jobs;

use App\Models\Product;
use App\Services\Ai\GeminiClient;
use App\Services\Ai\ProductEnricher;
use App\Services\Catalog\FixedConversions;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Asks the AI for purchase details of a product. Instances without an API
 * key only settle the conversions that rules decide.
 */
class EnrichProduct implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 60;

    public function __construct(public Product $product) {}

    public function uniqueId(): string
    {
        return (string) $this->product->id;
    }

    public function handle(GeminiClient $gemini, ProductEnricher $enricher, FixedConversions $fixed): void
    {
        if ($gemini->isConfigured()) {
            $enricher->enrich($this->product);
        } else {
            $fixed->settle($this->product);
        }
    }
}
