<?php

return [
    // Minutos que se considera que un socio esta adentro despues de pasar el molinete
    'permanencia_minutos' => (int) env('GYM_PERMANENCIA_MINUTOS', 90),

    // Si el agente de una sede no reporta en estos minutos, se marca offline
    'agente_offline_minutos' => (int) env('GYM_AGENTE_OFFLINE_MINUTOS', 5),
];
