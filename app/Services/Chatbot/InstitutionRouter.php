<?php

namespace App\Services\Chatbot;

final class InstitutionRouter
{
    public const EAST_SANSKARA = 'east_sanskara';
    public const WESTSCIENCE = 'westscience';

    public function detect(string $message, ?string $currentScope = null): string
    {
        $text = TextNormalizer::normalize($message);

        if (preg_match('/\b(?:west science|westscience|west\s*science)\b/u', $text)
            || preg_match('/\b(?:jakws|jekws|jmws|wsis|wsshs|wsjee|wsee|wsbm|wsaf|wsist|wsa|jpws|jpdws|jpkws|jgws|wsiss|wslhr|wsnt|jbmws|jhhws|sdi)\b/u', $text)) {
            return self::WESTSCIENCE;
        }

        if (preg_match('/\b(?:east(?:a|a)south|eastasouth|sanskara)\b/u', $text)) {
            return self::EAST_SANSKARA;
        }

        return $currentScope === self::WESTSCIENCE
            ? self::WESTSCIENCE
            : self::EAST_SANSKARA;
    }

    public function label(string $scope): string
    {
        return $scope === self::WESTSCIENCE
            ? 'WestScience Press'
            : 'Eastasouth Institute dan Sanskara';
    }
}
