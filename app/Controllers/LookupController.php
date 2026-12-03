<?php

namespace ANPN\Controllers;

use ANPN\Models\LookupModel;
use PDOException;

final class LookupController
{
    public function __construct(private LookupModel $lookupModel)
    {
    }

    public function index(array $query): string
    {
        try {
            $agentId = (int)($query['id_agent'] ?? 0);
            $allContracts = filter_var($query['all_contracts'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $contracts = $this->lookupModel->contracts($agentId, $allContracts);
            $statuses = $this->lookupModel->statuses();
            $output = [];

            if (!\hasSpaceViewScope()) {
                $output = [
                    'postes' => $this->lookupModel->positions(),
                    'directions' => $this->lookupModel->directions(),
                    'services' => $this->lookupModel->services(),
                    'utilisateurs' => $this->lookupModel->users(),
                    'affectations' => $this->lookupModel->assignments(),
                    'contrats' => $contracts,
                    'situations' => $this->lookupModel->familySituations(),
                    'document_types' => $this->lookupModel->documentTypes(),
                    'statuts' => $statuses,
                ];
            } else {
                if (\canAccessSpace('agents')) {
                    $output['postes'] = $this->lookupModel->positions();
                    $output['affectations'] = $this->lookupModel->assignments();
                    $output['contrats'] = $contracts;
                    $output['situations'] = $this->lookupModel->familySituations();
                    $output['statuts'] = $statuses;
                }
                if (\canAccessSpace('dashboard')) {
                    $output['contrats'] = $contracts;
                    $output['statuts'] = $statuses;
                }
                if (\canAccessSpace('affectations')) {
                    $output['affectations'] = $this->lookupModel->assignments();
                }
                if (\canAccessSpace('structures')) {
                    $output['postes'] = $this->lookupModel->positions();
                    $output['directions'] = $this->lookupModel->directions();
                    $output['services'] = $this->lookupModel->services();
                }
                if (\canAccessSpace('documents')) {
                    $output['document_types'] = $this->lookupModel->documentTypes();
                }
            }

            return (string)json_encode(['success' => true] + $output);
        } catch (PDOException $error) {
            http_response_code(500);
            return (string)json_encode(['success' => false, 'error' => $error->getMessage()]);
        }
    }
}
