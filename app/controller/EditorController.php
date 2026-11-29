<?php

namespace app\controller;

class EditorController
{
    // Valor especial del desplegable de categoría: "+ Nueva categoría"
    private const CATEGORIA_NUEVA = '__nueva__';

    private $renderer;
    private $editorModel;
    private $categoriaModel;

    public function __construct($renderer, $editorModel, $categoriaModel)
    {
        if (empty($_SESSION['usuario_logueado'])) {
            header("Location: " . BASE_URL . "/login");
            exit();
        }

        if (!in_array($_SESSION['id_rol'] ?? 0, [2, 3])) {
            header("Location: " . BASE_URL . "/lobby");
            exit();
        }

        $this->renderer = $renderer;
        $this->editorModel = $editorModel;
        $this->categoriaModel = $categoriaModel;
    }

    public function index()
    {
        $datosParaVista = [
            'reportes' => $this->editorModel->obtenerReportesPendientes(),
            'sugeridas' => $this->editorModel->obtenerSugeridas(),
            // Para reasignar una sugerencia con categoría nueva a una categoría existente
            'categorias_activas' => $this->categoriaModel->obtenerActivas()
        ];

        $mensaje = $_GET['mensaje'] ?? '';
        if ($mensaje === 'reporte_desestimado') {
            $datosParaVista['alerta_exito'] = 'El reporte fue desestimado.';
        } elseif ($mensaje === 'sugerencia_aprobada') {
            $datosParaVista['alerta_exito'] = 'La sugerencia fue aprobada y ya está activa en el juego.';
        } elseif ($mensaje === 'sugerencia_rechazada') {
            $datosParaVista['alerta_exito'] = 'La sugerencia fue rechazada y eliminada.';
        } elseif ($mensaje === 'categoria_invalida') {
            $datosParaVista['alerta_error'] = 'Revisá la categoría: elegí una existente válida o un color válido para la nueva.';
        } elseif ($mensaje === 'alta_aplicada') {
            $datosParaVista['alerta_exito'] = 'La pregunta fue creada y ya está activa en el juego.';
        } elseif ($mensaje === 'baja_aplicada') {
            $datosParaVista['alerta_exito'] = 'La pregunta fue eliminada.';
        }

        $this->renderer->renderiza('editor', $datosParaVista);
    }

    public function preguntas()
    {
        // Filtros que llegan por la URL (?categoria=...&dificultad=...&estado=...).
        // Solo se aceptan valores válidos; cualquier otro se ignora.
        $categoria = trim($_GET['categoria'] ?? '');
        $dificultad = $_GET['dificultad'] ?? '';
        $estado = $_GET['estado'] ?? '';

        // Estados del catálogo (las sugeridas tienen su propia sección en el panel)
        $estadosValidos = [
            'activa' => 'Activa',
            'eliminada' => 'Eliminada'
        ];

        $nombresCategorias = $this->categoriaModel->obtenerNombresActivos();

        if (!in_array($categoria, $nombresCategorias, true)) {
            $categoria = '';
        }
        if (!in_array($dificultad, ['facil', 'intermedio', 'dificil'], true)) {
            $dificultad = '';
        }
        if (!array_key_exists($estado, $estadosValidos)) {
            $estado = '';
        }

        $filtros = [
            'categoria' => $categoria ?: null,
            'dificultad' => $dificultad ?: null,
            'estado' => $estado ?: null
        ];

        // Query string con los filtros activos para conservarlos al paginar
        $filtros_query = array_filter([
            'categoria' => $categoria,
            'dificultad' => $dificultad,
            'estado' => $estado
        ]);
        $query_filtros = $filtros_query ? '&' . http_build_query($filtros_query) : '';

        $por_pagina = 8;
        $pagina = max(1, (int) ($_GET['pagina'] ?? 1));

        $total_preguntas = $this->editorModel->contarPreguntas($filtros);
        $total_paginas = max(1, (int) ceil($total_preguntas / $por_pagina));
        $pagina_actual = min($pagina, $total_paginas);
        $offset = ($pagina_actual - 1) * $por_pagina;

        $preguntas = $this->editorModel->obtenerTodasLasPreguntas($filtros, $por_pagina, $offset);

        $ventana = 7;
        $inicio = max(1, $pagina_actual - 3);
        $fin = min($total_paginas, $inicio + $ventana - 1);
        if (($fin - $inicio + 1) < $ventana) {
            $inicio = max(1, $fin - $ventana + 1);
        }

        $paginas = [];
        for ($i = $inicio; $i <= $fin; $i++) {
            $paginas[] = [
                'numero' => $i,
                'activa' => ($i === $pagina_actual),
                'query_filtros' => $query_filtros
            ];
        }

        // Categorías activas (ya vienen ordenadas alfabéticamente) para el desplegable del filtro
        $categorias = array_map(function ($cat) use ($categoria) {
            return ['nombre' => $cat, 'seleccionada' => ($cat === $categoria)];
        }, $nombresCategorias);

        $dificultades = [];
        foreach (['facil' => 'Fácil', 'intermedio' => 'Intermedio', 'dificil' => 'Difícil'] as $valor => $nombre) {
            $dificultades[] = ['valor' => $valor, 'nombre' => $nombre, 'seleccionada' => ($valor === $dificultad)];
        }

        $estados = [];
        foreach ($estadosValidos as $valor => $nombre) {
            $estados[] = ['valor' => $valor, 'nombre' => $nombre, 'seleccionada' => ($valor === $estado)];
        }

        $datosParaVista = [
            'preguntas' => $preguntas,
            'total_preguntas' => $total_preguntas,
            'categorias' => $categorias,
            'dificultades' => $dificultades,
            'estados' => $estados,
            'hay_filtro' => ($categoria !== '' || $dificultad !== '' || $estado !== ''),
            'mostrar_paginacion' => ($total_paginas > 1),
            'pagina_actual' => $pagina_actual,
            'total_paginas' => $total_paginas,
            'tiene_anterior' => ($pagina_actual > 1),
            'pagina_anterior' => $pagina_actual - 1,
            'tiene_siguiente' => ($pagina_actual < $total_paginas),
            'pagina_siguiente' => $pagina_actual + 1,
            'query_filtros' => $query_filtros,
            'paginas' => $paginas
        ];

        $mensaje = $_GET['mensaje'] ?? '';
        if ($mensaje === 'edicion_aplicada') {
            $datosParaVista['alerta_exito'] = 'Los cambios se guardaron y ya están aplicados.';
        } elseif ($mensaje === 'baja_aplicada') {
            $datosParaVista['alerta_exito'] = 'La pregunta fue eliminada.';
        } elseif ($mensaje === 'reactivacion_bloqueada') {
            $datosParaVista['alerta_error'] = 'No se puede reactivar: la categoría de la pregunta está dada de baja. Primero reactivá la categoría.';
        } elseif ($mensaje === 'reactivacion_aplicada') {
            $datosParaVista['alerta_exito'] = 'La pregunta fue reactivada y vuelve a estar en el juego.';
        }

        $this->renderer->renderiza('editorPreguntas', $datosParaVista);
    }

    public function editar()
    {
        $id_pregunta = $_GET['id'] ?? null;

        if (!$id_pregunta) {
            header("Location: " . BASE_URL . "/editor/preguntas");
            exit();
        }

        $pregunta = $this->editorModel->obtenerPreguntaPorId($id_pregunta);
        $respuestas = $this->editorModel->obtenerRespuestasDePregunta($id_pregunta);

        // Solo se editan preguntas activas (no las eliminadas ni las sugeridas)
        if (!$pregunta || $pregunta['estado'] !== 'activa') {
            header("Location: " . BASE_URL . "/editor/preguntas");
            exit();
        }

        $correcta = null;
        $incorrectas = [];
        foreach ($respuestas as $r) {
            if ($r['es_correcta'] == 1) {
                $correcta = $r['texto_respuesta'];
            } else {
                $incorrectas[] = $r['texto_respuesta'];
            }
        }

        $categorias = array_map(function ($cat) use ($pregunta) {
            return [
                'nombre' => $cat,
                'seleccionada' => ($pregunta['categoria'] === $cat)
            ];
        }, $this->categoriaModel->obtenerNombresActivos());

        $datosParaVista = [
            'id_pregunta' => $id_pregunta,
            'texto_pregunta' => $pregunta['texto_pregunta'],
            'categoria' => $pregunta['categoria'],
            'categorias' => $categorias,
            'dificultad' => $pregunta['dificultad'],
            'respuesta_correcta' => $correcta ?? '',
            'incorrecta_1' => $incorrectas[0] ?? '',
            'incorrecta_2' => $incorrectas[1] ?? '',
            'incorrecta_3' => $incorrectas[2] ?? '',
            'es_facil' => ($pregunta['dificultad'] === 'facil'),
            'es_intermedio' => ($pregunta['dificultad'] === 'intermedio'),
            'es_dificil' => ($pregunta['dificultad'] === 'dificil')
        ];

        $this->renderer->renderiza('editorEditar', $datosParaVista);
    }

    public function guardarEdicion()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: " . BASE_URL . "/editor/preguntas");
            exit();
        }

        $id_pregunta = $_POST['id_pregunta'] ?? null;
        $datos = $this->extraerDatosPregunta();

        if (!$id_pregunta || !$datos) {
            header("Location: " . BASE_URL . "/editor/preguntas");
            exit();
        }

        $pregunta = $this->editorModel->obtenerPreguntaPorId($id_pregunta);
        if (!$pregunta || $pregunta['estado'] !== 'activa') {
            header("Location: " . BASE_URL . "/editor/preguntas");
            exit();
        }

        // Editor y admin: los cambios se aplican en el momento
        $this->editorModel->aplicarEdicion($id_pregunta, $datos);

        header("Location: " . BASE_URL . "/editor/preguntas?mensaje=edicion_aplicada");
        exit();
    }

    public function eliminar()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: " . BASE_URL . "/editor/preguntas");
            exit();
        }

        $id_pregunta = $_POST['id_pregunta'] ?? null;

        // Baja lógica: la pregunta queda "eliminada" y se puede reactivar
        if ($id_pregunta) {
            $this->editorModel->eliminar($id_pregunta);
        }

        header("Location: " . BASE_URL . "/editor/preguntas?mensaje=baja_aplicada");
        exit();
    }

    public function reactivar()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: " . BASE_URL . "/editor/preguntas");
            exit();
        }

        $id_pregunta = $_POST['id_pregunta'] ?? null;

        if ($id_pregunta) {
            $this->editorModel->reactivar($id_pregunta);
        }

        // Si sigue eliminada es porque su categoría está dada de baja
        $pregunta = $id_pregunta ? $this->editorModel->obtenerPreguntaPorId($id_pregunta) : null;
        if ($pregunta && $pregunta['estado'] === 'eliminada') {
            $mensaje = 'reactivacion_bloqueada';
        } else {
            $mensaje = 'reactivacion_aplicada';
        }
        header("Location: " . BASE_URL . "/editor/preguntas?mensaje=" . $mensaje);
        exit();
    }

    public function agregar()
    {
        $datosParaVista = [
            'categorias' => $this->categoriaModel->obtenerActivas(),
            'requiere_categoria_nueva' => true
        ];

        $mensaje = $_GET['mensaje'] ?? '';
        if ($mensaje === 'error') {
            $datosParaVista['alerta_error'] = 'Completá todos los campos correctamente.';
        } elseif ($mensaje === 'categoria_invalida') {
            $datosParaVista['alerta_error'] = 'La categoría nueva necesita un nombre de 3 a 40 caracteres (letras, números y espacios) y un color válido.';
        }
        $this->renderer->renderiza('editorAgregar', $datosParaVista);
    }

    public function guardarPregunta()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: " . BASE_URL . "/editor/agregar");
            exit();
        }

        $datos = $this->extraerDatosPregunta(true);

        if (!$datos) {
            header("Location: " . BASE_URL . "/editor/agregar?mensaje=error");
            exit();
        }

        // Categoría nueva creada junto con la pregunta (queda activa)
        if ($datos['categoria'] === self::CATEGORIA_NUEVA) {
            $nombre = \app\model\CategoriaModel::normalizarNombre($_POST['categoria_nueva'] ?? '');
            $color = $_POST['color_categoria'] ?? '';

            if (!\app\model\CategoriaModel::nombreValido($nombre) || !\app\model\CategoriaModel::colorValido($color)) {
                header("Location: " . BASE_URL . "/editor/agregar?mensaje=categoria_invalida");
                exit();
            }

            $datos['categoria'] = $this->categoriaModel->crearOAprobar($nombre, $color);
        }

        // La pregunta queda activa y entra al juego en el momento
        $id_pregunta = $this->editorModel->crearPregunta($datos);

        if ($id_pregunta) {
            header("Location: " . BASE_URL . "/editor/index?mensaje=alta_aplicada");
        } else {
            header("Location: " . BASE_URL . "/editor/agregar?mensaje=error");
        }
        exit();
    }

    public function desestimarReporte()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: " . BASE_URL . "/editor/index");
            exit();
        }

        $id_reporte = $_POST['id_reporte'] ?? null;

        if ($id_reporte) {
            $this->editorModel->desestimarReporte($id_reporte);
        }

        header("Location: " . BASE_URL . "/editor/index?mensaje=reporte_desestimado");
        exit();
    }

    public function editarDesdeReporte()
    {
        $id_reporte = $_GET['id'] ?? null;

        if (!$id_reporte) {
            header("Location: " . BASE_URL . "/editor/index");
            exit();
        }

        $reporte = $this->editorModel->obtenerReportePorId($id_reporte);

        if (!$reporte || $reporte['estado'] !== 'pendiente') {
            header("Location: " . BASE_URL . "/editor/index");
            exit();
        }

        header("Location: " . BASE_URL . "/editor/editar?id=" . $reporte['id_pregunta']);
        exit();
    }

    public function eliminarDesdeReporte()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: " . BASE_URL . "/editor/index");
            exit();
        }

        $id_reporte = $_POST['id_reporte'] ?? null;

        if ($id_reporte) {
            $reporte = $this->editorModel->obtenerReportePorId($id_reporte);
            if ($reporte && $reporte['estado'] === 'pendiente') {
                $this->editorModel->eliminar($reporte['id_pregunta']);
                $this->editorModel->desestimarReporte($id_reporte);
            }
        }

        header("Location: " . BASE_URL . "/editor/index?mensaje=baja_aplicada");
        exit();
    }

    public function aprobarSugerencia()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: " . BASE_URL . "/editor/index");
            exit();
        }

        $id_pregunta = $_POST['id_pregunta'] ?? null;
        $pregunta = $id_pregunta ? $this->editorModel->obtenerPreguntaPorId($id_pregunta) : null;

        if (!$pregunta || $pregunta['estado'] !== 'sugerida') {
            header("Location: " . BASE_URL . "/editor/index");
            exit();
        }

        $categoria = $this->categoriaModel->buscarPorNombre($pregunta['categoria']);

        // La sugerencia trae una categoría nueva: el editor la crea (eligiendo el color) o pasa la pregunta a una existente
        if (!$categoria || $categoria['estado'] !== 'activa') {
            $accion = $_POST['accion_categoria'] ?? 'crear';

            if ($accion === 'existente') {
                $existente = $_POST['categoria_existente'] ?? '';
                if (!in_array($existente, $this->categoriaModel->obtenerNombresActivos(), true)) {
                    header("Location: " . BASE_URL . "/editor/index?mensaje=categoria_invalida");
                    exit();
                }
                $this->editorModel->cambiarCategoria($id_pregunta, $existente);
                // La categoría sugerida ya no la usa nadie: se descarta
                if ($categoria) {
                    $this->categoriaModel->eliminarSiNoSeUsa($categoria['nombre']);
                }
            } else {
                // Solo se crea si es realmente nueva: si ya está propuesta o dada de baja, hay que usar una existente
                $color = $_POST['color_categoria'] ?? '';
                if (($categoria['estado'] ?? null) !== 'sugerida' || !\app\model\CategoriaModel::colorValido($color)) {
                    header("Location: " . BASE_URL . "/editor/index?mensaje=categoria_invalida");
                    exit();
                }
                // La categoría nueva se activa junto con la sugerencia aprobada.
                $this->categoriaModel->crearOAprobar($categoria['nombre'], $color);
            }
        }

        $this->editorModel->aprobarSugerencia($id_pregunta);

        header("Location: " . BASE_URL . "/editor/index?mensaje=sugerencia_aprobada");
        exit();
    }

    public function rechazarSugerencia()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: " . BASE_URL . "/editor/index");
            exit();
        }

        $id_pregunta = $_POST['id_pregunta'] ?? null;

        if ($id_pregunta) {
            $pregunta = $this->editorModel->obtenerPreguntaPorId($id_pregunta);
            $this->editorModel->rechazarSugerencia($id_pregunta);

            // Si traía una categoría nueva que no usa ninguna otra pregunta, se descarta
            if ($pregunta) {
                $this->categoriaModel->eliminarSiNoSeUsa($pregunta['categoria']);
            }
        }

        header("Location: " . BASE_URL . "/editor/index?mensaje=sugerencia_rechazada");
        exit();
    }

    // ===================== ABM de categorías =====================

    // Lista de categorías con su color, estado y cantidad de preguntas
    public function categorias()
    {
        // Filtro por estado (?estado=...). Solo se aceptan valores válidos.
        $estadosValidos = [
            'activa' => 'Activa',
            'inactiva' => 'Dada de baja'
        ];
        $estado = $_GET['estado'] ?? '';
        if (!array_key_exists($estado, $estadosValidos)) {
            $estado = '';
        }

        $estados = [];
        foreach ($estadosValidos as $valor => $nombre) {
            $estados[] = ['valor' => $valor, 'nombre' => $nombre, 'seleccionada' => ($valor === $estado)];
        }

        $categorias = $this->categoriaModel->obtenerTodasConConteo($estado ?: null);

        $datosParaVista = [
            'categorias' => $categorias,
            'total_categorias' => count($categorias),
            'estados' => $estados,
            'hay_filtro' => ($estado !== '')
        ];

        $mensajes = [
            'categoria_creada' => ['alerta_exito', 'La categoría se creó y ya está disponible.'],
            'categoria_editada' => ['alerta_exito', 'La categoría se actualizó.'],
            'categoria_baja' => ['alerta_exito', 'La categoría se dio de baja. Ya no aparece en el juego ni en los formularios.'],
            'categoria_reactivada' => ['alerta_exito', 'La categoría se reactivó.'],
            'baja_bloqueada' => ['alerta_error', 'No se puede dar de baja: la categoría tiene preguntas activas o sugeridas. Primero movelas a otra categoría o eliminalas (las eliminadas no cuentan).']
        ];
        $mensaje = $_GET['mensaje'] ?? '';
        if (isset($mensajes[$mensaje])) {
            $datosParaVista[$mensajes[$mensaje][0]] = $mensajes[$mensaje][1];
        }

        $this->renderer->renderiza('editorCategorias', $datosParaVista);
    }

    public function editarCategoria()
    {
        $categoria = $this->categoriaModel->obtenerPorId($_GET['id'] ?? 0);

        if (!$categoria || !in_array($categoria['estado'], ['activa', 'inactiva'], true)) {
            header("Location: " . BASE_URL . "/editor/categorias");
            exit();
        }

        $datosParaVista = $categoria;
        $this->agregarErrorCategoria($datosParaVista);

        $this->renderer->renderiza('editorCategoriaEditar', $datosParaVista);
    }

    // Formulario para crear una categoría (mismo formulario que el de editar)
    public function agregarCategoria()
    {
        $datosParaVista = [
            'es_nueva' => true,
            'id_categoria' => 0,
            'color' => \app\model\CategoriaModel::COLOR_POR_DEFECTO
        ];
        $this->agregarErrorCategoria($datosParaVista);

        $this->renderer->renderiza('editorCategoriaEditar', $datosParaVista);
    }

    private function agregarErrorCategoria(&$datosParaVista)
    {
        $errores = [
            'nombre_invalido' => 'El nombre tiene que tener entre 3 y 40 caracteres (letras, números y espacios).',
            'nombre_repetido' => 'Ya existe otra categoría con ese nombre.',
            'color_invalido' => 'Elegí un color válido.'
        ];
        $mensaje = $_GET['mensaje'] ?? '';
        if (isset($errores[$mensaje])) {
            $datosParaVista['alerta_error'] = $errores[$mensaje];
        }
    }

    public function guardarCategoria()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: " . BASE_URL . "/editor/categorias");
            exit();
        }

        // id 0 = categoría nueva; si no, se edita una existente
        $id = (int) ($_POST['id_categoria'] ?? 0);
        $esNueva = ($id === 0);

        if (!$esNueva) {
            $categoria = $this->categoriaModel->obtenerPorId($id);
            if (!$categoria || !in_array($categoria['estado'], ['activa', 'inactiva'], true)) {
                header("Location: " . BASE_URL . "/editor/categorias");
                exit();
            }
        }

        $volver = $esNueva
            ? BASE_URL . "/editor/agregarCategoria?mensaje="
            : BASE_URL . "/editor/editarCategoria?id=" . $id . "&mensaje=";
        $nombre = \app\model\CategoriaModel::normalizarNombre($_POST['nombre'] ?? '');
        $color = $_POST['color'] ?? '';

        if (!\app\model\CategoriaModel::nombreValido($nombre)) {
            header("Location: " . $volver . "nombre_invalido");
            exit();
        }
        if (!\app\model\CategoriaModel::colorValido($color)) {
            header("Location: " . $volver . "color_invalido");
            exit();
        }

        // No puede quedar igual que otra categoría (sin importar mayúsculas ni tildes)
        $otra = $this->categoriaModel->buscarPorNombre($nombre);
        if ($otra && (int) $otra['id_categoria'] !== $id) {
            header("Location: " . $volver . "nombre_repetido");
            exit();
        }

        if ($esNueva) {
            $this->categoriaModel->crearOAprobar($nombre, $color);
            header("Location: " . BASE_URL . "/editor/categorias?mensaje=categoria_creada");
            exit();
        }

        $this->categoriaModel->actualizar($id, $nombre, $color);

        header("Location: " . BASE_URL . "/editor/categorias?mensaje=categoria_editada");
        exit();
    }

    public function bajaCategoria()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: " . BASE_URL . "/editor/categorias");
            exit();
        }

        $id = (int) ($_POST['id_categoria'] ?? 0);
        $this->categoriaModel->darDeBaja($id);

        // Si sigue activa es porque tenía preguntas (o no existía)
        $despues = $this->categoriaModel->obtenerPorId($id);
        $mensaje = ($despues && $despues['estado'] === 'inactiva') ? 'categoria_baja' : 'baja_bloqueada';

        header("Location: " . BASE_URL . "/editor/categorias?mensaje=" . $mensaje);
        exit();
    }

    public function reactivarCategoria()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: " . BASE_URL . "/editor/categorias");
            exit();
        }

        $this->categoriaModel->reactivar((int) ($_POST['id_categoria'] ?? 0));

        header("Location: " . BASE_URL . "/editor/categorias?mensaje=categoria_reactivada");
        exit();
    }

    // $permitirNueva: true solo en "Agregar pregunta", donde se puede crear una categoría nueva
    private function extraerDatosPregunta($permitirNueva = false)
    {
        $texto_pregunta = trim($_POST['texto_pregunta'] ?? '');
        $categoria = trim($_POST['categoria'] ?? '');
        $dificultad = $_POST['dificultad'] ?? 'facil';
        $respuesta_correcta = trim($_POST['respuesta_correcta'] ?? '');
        $incorrecta_1 = trim($_POST['incorrecta_1'] ?? '');
        $incorrecta_2 = trim($_POST['incorrecta_2'] ?? '');
        $incorrecta_3 = trim($_POST['incorrecta_3'] ?? '');

        if ($texto_pregunta === '' || $categoria === '' || $respuesta_correcta === '' ||
            $incorrecta_1 === '' || $incorrecta_2 === '' || $incorrecta_3 === '') {
            return null;
        }

        if (!in_array($dificultad, ['facil', 'intermedio', 'dificil'])) {
            $dificultad = 'facil';
        }

        $esNueva = $permitirNueva && $categoria === self::CATEGORIA_NUEVA;
        if (!$esNueva && !in_array($categoria, $this->categoriaModel->obtenerNombresActivos(), true)) {
            return null;
        }

        return [
            'texto_pregunta' => $texto_pregunta,
            'categoria' => $categoria,
            'dificultad' => $dificultad,
            'respuesta_correcta' => $respuesta_correcta,
            'incorrecta_1' => $incorrecta_1,
            'incorrecta_2' => $incorrecta_2,
            'incorrecta_3' => $incorrecta_3
        ];
    }
}
