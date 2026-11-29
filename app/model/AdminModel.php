<?php

namespace app\model;

class AdminModel
{
    private $database;

    public function __construct($database)
    {
        $this->database = $database;
    }

    // =====================================================================
    // ESTADÍSTICAS
    // =====================================================================

    // Devuelve la condición SQL para filtrar una columna de fecha por el período elegido.
    // $columna siempre la escribe el código (nunca viene del usuario) y $periodo ya llega validado.
    private function condicionPeriodo($columna, $periodo)
    {
        switch ($periodo) {
            case 'dia':
                return "DATE($columna) = CURDATE()";
            case 'semana':
                return "YEARWEEK($columna, 1) = YEARWEEK(CURDATE(), 1)";
            case 'mes':
                return "YEAR($columna) = YEAR(CURDATE()) AND MONTH($columna) = MONTH(CURDATE())";
            case 'anio':
                return "YEAR($columna) = YEAR(CURDATE())";
            default:
                return "1 = 1"; // 'todo': sin filtro
        }
    }

    private function contar($sql)
    {
        $fila = $this->database->queryOne($sql);
        return $fila ? (int) $fila['cantidad'] : 0;
    }

    public function obtenerEstadisticas($periodo)
    {
        $fechaPartida = $this->condicionPeriodo('p.fecha_inicio', $periodo);
        $fechaRegistro = $this->condicionPeriodo('fecha_registro', $periodo);
        $fechaCreacion = $this->condicionPeriodo('fecha_creacion', $periodo);

        // ---------- Indicadores generales ----------
        $indicadores = [
            // Usuarios registrados con la cuenta activada, de cualquier rol: todos pueden jugar
            // (es una foto del momento, no depende del período)
            'jugadores' => $this->contar(
                "SELECT COUNT(*) AS cantidad FROM usuarios WHERE cuenta_validada = 1"
            ),
            // Usuarios que jugaron al menos una partida en el período (cualquier rol)
            'jugadores_activos' => $this->contar(
                "SELECT COUNT(DISTINCT p.id_usuario) AS cantidad FROM partida p
                 WHERE p.estado != 'en_curso' AND $fechaPartida"
            ),
            'partidas' => $this->contar(
                "SELECT COUNT(*) AS cantidad FROM partida p
                 WHERE p.estado != 'en_curso' AND $fechaPartida"
            ),
            // Preguntas que hoy están en el juego (es una foto del momento actual)
            'preguntas_en_juego' => $this->contar(
                "SELECT COUNT(*) AS cantidad FROM pregunta WHERE estado = 'activa'"
            ),
            'preguntas_creadas' => $this->contar(
                "SELECT COUNT(*) AS cantidad FROM pregunta WHERE $fechaCreacion"
            ),
            'usuarios_nuevos' => $this->contar(
                "SELECT COUNT(*) AS cantidad FROM usuarios WHERE $fechaRegistro"
            )
        ];

        // ---------- % de respuestas correctas por usuario ----------
        $aciertos = $this->database->queryAll(
            "SELECT u.nombre_usuario AS etiqueta,
                    COUNT(*) AS respondidas,
                    SUM(pp.es_correcta) AS correctas,
                    ROUND(100 * SUM(pp.es_correcta) / COUNT(*), 1) AS porcentaje
             FROM partida_pregunta pp
             JOIN partida p ON p.id_partida = pp.id_partida
             JOIN usuarios u ON u.id_usuario = p.id_usuario
             WHERE $fechaPartida
             GROUP BY u.id_usuario, u.nombre_usuario
             ORDER BY porcentaje DESC, respondidas DESC"
        );

        // ---------- Usuarios registrados en el período, por país / sexo / edad ----------
        $porPais = $this->database->queryAll(
            "SELECT pais AS etiqueta, COUNT(*) AS cantidad
             FROM usuarios
             WHERE cuenta_validada = 1 AND $fechaRegistro
             GROUP BY pais
             ORDER BY cantidad DESC, pais ASC"
        );

        $porSexo = $this->database->queryAll(
            "SELECT sexo AS etiqueta, COUNT(*) AS cantidad
             FROM usuarios
             WHERE cuenta_validada = 1 AND $fechaRegistro
             GROUP BY sexo
             ORDER BY cantidad DESC"
        );

        // Grupos de edad: menores (< 18), medio (18 a 64) y jubilados (65 o más)
        $porEdad = $this->database->queryAll(
            "SELECT CASE
                        WHEN YEAR(CURDATE()) - anio_nacimiento < 18 THEN 'Menores (-18)'
                        WHEN YEAR(CURDATE()) - anio_nacimiento >= 65 THEN 'Jubilados (65 o más)'
                        ELSE 'Medio (18 a 64)'
                    END AS etiqueta,
                    COUNT(*) AS cantidad
             FROM usuarios
             WHERE cuenta_validada = 1 AND $fechaRegistro
             GROUP BY etiqueta"
        );

        // Se muestran siempre los 3 grupos, en orden y aunque alguno tenga 0
        $edades = ['Menores (-18)' => 0, 'Medio (18 a 64)' => 0, 'Jubilados (65 o más)' => 0];
        foreach ($porEdad as $fila) {
            $edades[$fila['etiqueta']] = (int) $fila['cantidad'];
        }
        $porEdad = [];
        foreach ($edades as $etiqueta => $cantidad) {
            $porEdad[] = ['etiqueta' => $etiqueta, 'cantidad' => $cantidad];
        }

        // MySQL devuelve los números como texto: se pasan a número para el JSON
        foreach ($aciertos as &$a) {
            $a['respondidas'] = (int) $a['respondidas'];
            $a['correctas'] = (int) $a['correctas'];
            $a['porcentaje'] = (float) $a['porcentaje'];
        }
        unset($a);
        foreach ($porPais as &$fila) {
            $fila['cantidad'] = (int) $fila['cantidad'];
        }
        unset($fila);
        foreach ($porSexo as &$fila) {
            $fila['cantidad'] = (int) $fila['cantidad'];
        }
        unset($fila);

        return [
            'periodo' => $periodo,
            'indicadores' => $indicadores,
            'aciertos_por_usuario' => $aciertos,
            'usuarios_por_pais' => $porPais,
            'usuarios_por_sexo' => $porSexo,
            'usuarios_por_edad' => $porEdad
        ];
    }
}
