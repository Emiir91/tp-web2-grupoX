<?php

namespace app\controller;

use app\service\AdminService;

class AdminController
{
    private $renderer;
    private $adminService;

    public function __construct($renderer, AdminService $adminService)
    {
        if (empty($_SESSION['usuario_logueado'])) {
            header("Location: " . BASE_URL . "/login");
            exit();
        }

        if (($_SESSION['id_rol'] ?? 0) != 3) {
            header("Location: " . BASE_URL . "/lobby");
            exit();
        }

        $this->renderer = $renderer;
        $this->adminService = $adminService;
    }

    // El panel de admin son las estadísticas (la edición de preguntas y categorías está en el panel de editor)
    public function index()
    {
        $this->estadisticas();
    }

    // Pantalla de estadísticas. Los datos los pide el JavaScript por AJAX a datosEstadisticas().
    public function estadisticas()
    {
        $this->renderer->renderiza('adminEstadisticas', [
            'requiere_estadisticas' => true
        ]);
    }

    // Devuelve las estadísticas en JSON para el período elegido (dia, semana, mes, anio o todo)
    public function datosEstadisticas()
    {
        $estadisticas = $this->adminService->obtenerEstadisticas($_GET['periodo'] ?? 'todo');

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($estadisticas);
    }
}
