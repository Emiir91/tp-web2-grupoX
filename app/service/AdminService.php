<?php

namespace app\service;

use app\model\AdminModel;

class AdminService
{
    private const PERIODOS = ['dia', 'semana', 'mes', 'anio', 'todo'];

    private AdminModel $adminModel;

    public function __construct(AdminModel $adminModel)
    {
        $this->adminModel = $adminModel;
    }

    // Un período que no esté en la lista se toma como "todo"
    public function obtenerEstadisticas($periodo)
    {
        if (!in_array($periodo, self::PERIODOS, true)) {
            $periodo = 'todo';
        }

        return $this->adminModel->obtenerEstadisticas($periodo);
    }
}
