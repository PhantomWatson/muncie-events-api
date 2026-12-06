<?php

namespace App\Controller\Api\V1;

use App\Controller\ApiController;

/**
 * @property \App\Model\Table\LocationsTable $Locations
 */
class LocationsController extends ApiController
{
    /**
     * Initialize method
     *
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();

        // Allow unauthenticated requests for all actions
        $action = $this->getRequest()->getParam('action');
        $this->Authentication->allowUnauthenticated([$action]);
    }

    /**
     * GET /api/v1/locations endpoint
     *
     * Returns all locations
     *
     * @return void
     */
    public function index()
    {
        $this->request->allowMethod('get');

        $locations = $this->Locations
            ->find()
            ->orderByAsc('name')
            ->toArray();

        $this->set([
            'locations' => $locations,
        ]);
        $this->viewBuilder()->setOption('serialize', ['locations']);
    }
}
