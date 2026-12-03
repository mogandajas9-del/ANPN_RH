<?php

namespace ANPN\Support;

final class ContractLabel
{
    public static function normalize(string $label): string
    {
        $label = trim($label);
        if (preg_match('/stagiaire|stage/i', $label)) {
            return 'Convention de stage';
        }
        return $label !== '' ? $label : 'Contrat non renseigné';
    }
}
