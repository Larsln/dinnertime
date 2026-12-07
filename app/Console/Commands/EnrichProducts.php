<?php

namespace App\Console\Commands;

use App\Jobs\EnrichProduct;
use App\Models\Product;
use App\Services\Ai\GeminiClient;
use App\Services\Catalog\ConversionGaps;
use App\Services\Catalog\FixedConversions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('products:enrich {--all : Include products that lack nothing}')]
#[Description('Queue AI suggestions for product details, package sizes and conversions')]
class EnrichProducts extends Command
{
    /**
     * Settle the conversions rules decide for every product, then queue
     * the products that were never enriched or lack a conversion.
     */
    public function handle(GeminiClient $gemini, ConversionGaps $gaps, FixedConversions $fixed): int
    {
        if (! $gemini->isConfigured()) {
            $this->components->error('GEMINI_API_KEY is not set.');

            return self::FAILURE;
        }

        $products = Product::all()
            ->each($fixed->settle(...))
            ->filter(fn (Product $product) => $this->option('all') || $gaps->needsEnrichment($product));

        $products->each(fn (Product $product) => EnrichProduct::dispatch($product));
        $this->components->info("Queued {$products->count()} products.");

        return self::SUCCESS;
    }
}
