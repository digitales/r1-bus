<?php

namespace App\Support;

/**
 * Picks the drawing that goes with a reminder, by the words in it. The words
 * are always shown too, so a bad guess costs nothing.
 */
final class Pictogram
{
    public const DEFAULT = 'bell';

    /** The first that matches wins. */
    private const WORDS = [
        'swim' => 'swim\w*|pool',
        'kit' => 'pe|p\.e\.?|kit|trainers|football|gym\w*|sports?|dance|ballet|shoes?|wellies',
        'book' => 'books?|library|read\w*|homework|spellings?',
        'trip' => 'trips?|visit|coach|museum|farm|zoo',
        'music' => 'music|violin|piano|guitar|recorder|choir|singing|drums?',
        'food' => 'lunch\w*|snacks?|cakes?|bake|fruit|food|picnic',
        'party' => 'part(?:y|ies)|birthdays?|disco|fair|dress up|costumes?|non-uniform|mufti',
        'health' => 'dentist|doctor|nurse|optician|hospital|medicine|vaccin\w*|flu',
    ];

    public static function for(string $text): string
    {
        return array_find_key(self::WORDS, fn (string $words) => preg_match("/(?<!\w)(?:{$words})(?!\w)/iu", $text) === 1) ?? self::DEFAULT;
    }
}
