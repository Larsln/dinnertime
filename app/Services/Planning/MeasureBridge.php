<?php

namespace App\Services\Planning;

/**
 * Forecasts a product whose needs and stock come in two measures: its
 * base unit and pieces.
 *
 * Pieces a recipe asks for are taken from stock counted in pieces. Where
 * a need meets only stock in the other measure, the forecast carries a
 * question. Once the household said the stock covers the need, nothing is
 * bought for it and that stock is set aside, so no other meal counts on
 * it. An answer holds as long as need and stock stay what they were.
 */
class MeasureBridge
{
    private const float EPSILON = 1e-6;

    public function __construct(private readonly ProductLedger $ledger) {}

    /**
     * @param  list<StockLot>  $lots  Stock on hand in the base unit.
     * @param  float  $pieces  Stock on hand that is counted in pieces.
     * @param  ?array{answer: string, basis: string}  $answer  What the household said about the product's stock.
     */
    public function forecast(ProductNeed $need, array $lots, float $pieces, ?array $answer): ProductForecast
    {
        $unconverted = $need->unconverted;
        $served = min($unconverted[0] ?? 0, $pieces);
        $unconverted[0] = ($unconverted[0] ?? 0) - $served;
        $unconverted = array_filter($unconverted, fn (float $quantity) => $quantity > self::EPSILON);
        $spare = $pieces - $served;

        $plain = $this->run($need, $need->demands, $lots, $unconverted);
        $question = $this->question($plain, $unconverted, $spare);

        if ($question === null || $answer === null || $answer['basis'] !== $question->basis) {
            return $plain->asking($question);
        }

        if ($answer['answer'] !== StockQuestion::COVERED) {
            return $plain->asking($question->answered(StockQuestion::BUY));
        }

        $covered = $question->stockInPieces
            ? $this->run($need, [], $lots, $unconverted)->using($plain)
            : $this->run($need, $need->demands, [], []);

        return $covered->asking($question->answered(StockQuestion::COVERED));
    }

    /**
     * @param  list<Demand>  $demands
     * @param  list<StockLot>  $lots
     * @param  array<int, float>  $unconverted
     */
    private function run(ProductNeed $need, array $demands, array $lots, array $unconverted): ProductForecast
    {
        return $this->ledger->forecast(
            $need->product,
            $demands,
            array_map(fn (StockLot $lot) => clone $lot, $lots),
            $need->approximate,
            $need->unquantified,
            array_map(fn (int $unitId, float $quantity) => new UnconvertedAmount($unitId ?: null, $quantity), array_keys($unconverted), $unconverted),
            $need->pooled,
        );
    }

    /**
     * What to ask about a forecast: whether stock in the base unit covers
     * the needs that cannot be converted, or whether spare pieces cover
     * what would be bought in the base unit.
     *
     * @param  array<int, float>  $unconverted
     */
    private function question(ProductForecast $forecast, array $unconverted, float $spare): ?StockQuestion
    {
        $home = array_sum(array_map(fn (StockLot $lot) => $lot->isBought ? 0 : $lot->amount, $forecast->remainingLots));

        if ($unconverted !== [] && $home > self::EPSILON) {
            return new StockQuestion($home, false, $this->basis('base', $home, $unconverted));
        }

        if ($forecast->purchased > 0 && $spare > self::EPSILON) {
            return new StockQuestion($spare, true, $this->basis('pieces', $spare, [$forecast->needed]));
        }

        return null;
    }

    /**
     * @param  array<int, float>  $needs
     */
    private function basis(string $measure, float $stock, array $needs): string
    {
        ksort($needs);

        return md5((string) json_encode([$measure, round($stock, 3), array_map(fn (float $need) => round($need, 3), $needs)]));
    }
}
