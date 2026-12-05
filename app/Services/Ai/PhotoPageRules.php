<?php

namespace App\Services\Ai;

/**
 * What the recipe extraction is told when it reads photographed pages of
 * cookbooks or handwritten recipes instead of a video or web page.
 */
final class PhotoPageRules
{
    public const string SOURCE = 'the attached photos of cookbook pages or handwritten recipes';

    public const string INTRODUCTION = 'The photos are given in reading order, each preceded by its number. Read printed text and handwriting carefully.';

    public const string DISHES = 'A photographed page often holds several recipes, and a recipe often runs over several pages.';

    /**
     * Rules for telling recipes apart and joining them across pages.
     */
    public static function pages(): string
    {
        return <<<'RULES'
        Photos:
        - One photo can show several recipes. Return each of them as a recipe of its own.
        - Several photos can show one recipe that continues on the next page or on the back of a card, or the same page twice. Return it as a single recipe with everything that belongs to it, in the order it is cooked.
        - Only return recipes whose ingredients and steps are on the photos. Leave out a recipe that is cut off so far that it cannot be cooked, and ignore page numbers, tables of contents, advertisements and stains.
        - Never invent what cannot be read. If an amount is illegible or missing, estimate it realistically and set is_estimated to true.
        - Write out abbreviations such as "EL", "TL", "Pr." or "Pck." as the unit or word they stand for.
        - Notes in the margin and handwritten corrections belong to the recipe they are written next to and replace the text they correct.
        RULES;
    }

    /**
     * Rules for finding the picture of the dish on a page.
     */
    public static function cover(): string
    {
        return <<<'RULES'
        Cover image:
        - cover_photo: number of the photo that holds a printed or pasted picture of food placed with this recipe, null if none does. Cookbooks set the picture of a dish next to its recipe or on the facing page, so trust the layout. A page with text only has no picture.
        - cover_box: where the picture is on that photo, as [ymin, xmin, ymax, xmax] with values from 0 to 1000 relative to the height and width of the photo. Enclose the picture only, without text beside it. Empty if cover_photo is null.
        - cover_seconds: always empty.
        RULES;
    }

    /**
     * Fields a recipe carries in addition when it was read from photos.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function properties(): array
    {
        return [
            'cover_photo' => ['type' => 'INTEGER', 'nullable' => true],
            'cover_box' => ['type' => 'ARRAY', 'items' => ['type' => 'INTEGER']],
        ];
    }
}
