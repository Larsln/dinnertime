<?php

namespace App\Services\Planning;

/**
 * Stock of a product that is counted in another measure than what the
 * meals need of it, such as 700 g at home where a recipe asks for four
 * pieces. Nobody can tell from the numbers whether it is enough, so the
 * household is asked.
 */
final readonly class StockQuestion
{
    public const string COVERED = 'covered';

    public const string BUY = 'buy';

    /**
     * @param  float  $stockAmount  What is at home in the other measure.
     * @param  bool  $stockInPieces  Whether that stock is counted in pieces instead of the base unit.
     * @param  string  $basis  Fingerprint of the need and the stock an answer holds for.
     * @param  ?string  $answer  What the household said, if it still holds.
     */
    public function __construct(
        public float $stockAmount,
        public bool $stockInPieces,
        public string $basis,
        public ?string $answer = null,
    ) {}

    public function answered(string $answer): self
    {
        return new self($this->stockAmount, $this->stockInPieces, $this->basis, $answer);
    }

    /**
     * @return array{stock_amount: float, stock_in_pieces: bool, answer: ?string}
     */
    public function toArray(): array
    {
        return [
            'stock_amount' => round($this->stockAmount, 3),
            'stock_in_pieces' => $this->stockInPieces,
            'answer' => $this->answer,
        ];
    }
}
