<?php

if ($peticionAjax) {
    require_once '../models/bienvenidaVozModel.php';
} else {
    require_once './models/bienvenidaVozModel.php';
}

class bienvenidaVozController extends bienvenidaVozModel
{
    /**
     * Construye los datos del anuncio de bienvenida para el administrador.
     */
    public function obtener_datos_bienvenida_controller()
    {
        $resumen = self::obtener_resumen_atencion_model();

        $ahora = new DateTime('now', new DateTimeZone('America/La_Paz'));

        return [
            'ok'          => true,
            'activar'     => true,
            'usuario'     => trim((string)($_SESSION['nombre_smp'] ?? '')),
            'fecha_texto' => self::formatear_fecha_es($ahora),
            'hora_texto'  => self::formatear_hora_es($ahora),
            'resumen'     => $resumen,
        ];
    }

    private static function formatear_fecha_es(DateTime $dt)
    {
        $dias = [
            0 => 'domingo',
            1 => 'lunes',
            2 => 'martes',
            3 => 'miércoles',
            4 => 'jueves',
            5 => 'viernes',
            6 => 'sábado',
        ];
        $meses = [
            1  => 'enero',
            2  => 'febrero',
            3  => 'marzo',
            4  => 'abril',
            5  => 'mayo',
            6  => 'junio',
            7  => 'julio',
            8  => 'agosto',
            9  => 'septiembre',
            10 => 'octubre',
            11 => 'noviembre',
            12 => 'diciembre',
        ];

        $diaSemana = $dias[(int)$dt->format('w')] ?? '';
        $dia = (int)$dt->format('j');
        $mes = $meses[(int)$dt->format('n')] ?? '';
        $anio = $dt->format('Y');

        return "{$diaSemana} {$dia} de {$mes} de {$anio}";
    }

    private static function formatear_hora_es(DateTime $dt)
    {
        $hora24 = (int)$dt->format('G');
        $minuto = (int)$dt->format('i');

        if ($hora24 === 0) {
            $horaTexto = '12 de la noche';
        } elseif ($hora24 === 1) {
            $horaTexto = '1 de la madrugada';
        } elseif ($hora24 < 6) {
            $horaTexto = $hora24 . ' de la madrugada';
        } elseif ($hora24 < 12) {
            $horaTexto = $hora24 . ' de la mañana';
        } elseif ($hora24 === 12) {
            $horaTexto = '12 del mediodía';
        } elseif ($hora24 === 13) {
            $horaTexto = '1 de la tarde';
        } elseif ($hora24 < 19) {
            $horaTexto = ($hora24 - 12) . ' de la tarde';
        } else {
            $horaTexto = ($hora24 - 12) . ' de la noche';
        }

        if ($minuto === 0) {
            return $horaTexto . ' en punto';
        }

        $sufijoMin = $minuto === 1 ? 'minuto' : 'minutos';
        return "{$horaTexto} con {$minuto} {$sufijoMin}";
    }
}
