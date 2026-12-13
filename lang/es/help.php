<?php

return [
    'groups' => [
        'support' => 'Soporte',
    ],

    'guides' => [
        'feedback_support' => [
            'title' => 'Feedback y soporte',
            'summary' => 'Envía una solicitud, adjunta una captura y sigue su estado.',
            'body' => <<<'MD'
## Crear una solicitud

1. Abre el botón **Contactar soporte** en el menú lateral o en el centro de ayuda.
2. Indica el tipo: problema, idea de mejora o pregunta.
3. Describe qué esperabas y qué ocurrió.
4. Adjunta una captura si ayuda a entender el caso.
5. Envía la solicitud.

El panel registra la pantalla, la versión y el contexto técnico para facilitar el diagnóstico. Nunca incluyas contraseñas ni datos sensibles.

## Seguir el estado

En [Mis solicitudes](/support?mine=1) ves tus tickets y su estado: recibido, en progreso, esperando tu respuesta, resuelto o cerrado. Cuando soporte responda, recibirás una notificación.

## Reabrir un caso

Si un caso resuelto sigue afectándote, ábrelo y usa **Reabrir solicitud** para explicar qué falta.
MD,
        ],
    ],

    'faq' => [
        'contact_support' => [
            'title' => '¿Cómo contacto a soporte?',
            'summary' => 'Crea una solicitud desde el botón Contactar soporte.',
            'body' => 'Abre **Contactar soporte**, describe el problema y adjunta una captura si es útil. El panel añade automáticamente la pantalla, la versión y el contexto técnico para acelerar el diagnóstico.',
        ],
        'request_status' => [
            'title' => '¿Dónde veo el estado de mi solicitud?',
            'summary' => 'Consulta tus tickets en Mis solicitudes.',
            'body' => 'Entra en [Mis solicitudes](/support?mine=1). Cada ticket muestra su estado y la conversación. Cuando soporte responda o cambie el estado, recibirás una notificación.',
        ],
        'privacy' => [
            'title' => '¿Qué datos se envían en un ticket de soporte?',
            'summary' => 'Las imágenes quedan adjuntas al ticket y nunca se envían a la IA.',
            'body' => 'El asistente de soporte envía únicamente la descripción que escribes; las imágenes quedan adjuntas al ticket y no se envían a la IA. No incluyas contraseñas, tokens ni datos personales innecesarios.',
        ],
    ],
];
