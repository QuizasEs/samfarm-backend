<?php
    /* direccion del proyecto en local "cambiar una ves subido al servidor" */
    const SERVER_URL="http://localhost/samfarm-backend/";
    /* NOMPRE DE LA EMPRESA QUE SERA VISIBLE EN EL SERVIDOR */
    const COMPANY = "SAMFARM";
    /* MONEDA QUE SE TRABAJARA DENTRO DEL SISTEMA */
    const MONEDA = "Bs";

    /* sona horaria de bolivia  */
    date_default_timezone_set("America/La_Paz");

    /* duracion de la sesion: 8 horas de inactividad
       (debe ir antes de cualquier session_start del proyecto) */
    ini_set('session.gc_maxlifetime', 28800);

?>