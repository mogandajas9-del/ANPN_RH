<?php

namespace ANPN\Controllers;

use ANPN\Core\View;
use ANPN\Models\StructureModel;

final class StructuresController
{
    public function __construct(private StructureModel $structureModel)
    {
    }

    public function index(): string
    {
        if (!\canAccessSpace('structures')) {
            http_response_code(403);
            return View::render('errors/access_denied', [
                'pageTitle' => 'STRUCTURES ORGANISATIONNELLES',
            ]);
        }

        $groups = [
            'direction' => [],
            'service' => [],
            'cellule' => [],
            'parc' => [],
            'agence' => [],
        ];
        $structures = $this->structureModel->all();
        foreach ($structures as $structure) {
            $type = (string)$structure['type'];
            if (array_key_exists($type, $groups)) {
                $groups[$type][] = $structure;
            }
        }

        $servicesByDirection = [];
        $unassignedServices = [];
        $directionIds = array_fill_keys(array_map(
            static fn (array $direction): int => (int)$direction['id_structure'],
            $groups['direction']
        ), true);
        foreach ($groups['service'] as $service) {
            $parentId = (int)($service['parent_id'] ?? 0);
            if ($parentId > 0 && isset($directionIds[$parentId])) {
                $servicesByDirection[$parentId][] = $service;
            } else {
                $unassignedServices[] = $service;
            }
        }

        return View::render('structures', [
            'groups' => $groups,
            'servicesByDirection' => $servicesByDirection,
            'unassignedServices' => $unassignedServices,
            'totalStructures' => count($structures),
            'structureStats' => [
                ['label' => 'Structures au total', 'value' => count($structures), 'icon' => 'bi-diagram-3', 'tone' => 'total'],
                ['label' => 'Directions', 'value' => count($groups['direction']), 'icon' => 'bi-building', 'tone' => 'directions'],
                ['label' => 'Services', 'value' => count($groups['service']), 'icon' => 'bi-arrow-return-right', 'tone' => 'services'],
                ['label' => 'Cellules', 'value' => count($groups['cellule']), 'icon' => 'bi-grid-3x3-gap', 'tone' => 'cellules'],
                ['label' => 'Parcs nationaux', 'value' => count($groups['parc']), 'icon' => 'bi-tree', 'tone' => 'parcs'],
                ['label' => 'Secrétariats', 'value' => count($groups['agence']), 'icon' => 'bi-buildings', 'tone' => 'secretariats'],
            ],
            'canWriteData' => \canWriteData(),
        ]);
    }
}
