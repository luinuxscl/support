# support

Soporte con tickets para aplicaciones del kit [lnx](https://github.com/luinuxscl/lnx).

Licencia MIT.

---

## Instalación

1. Añade el repositorio VCS al `composer.json` de la aplicación anfitriona e instala el paquete:

```json
{
  "repositories": [
    {
      "type": "vcs",
      "url": "https://github.com/luinuxscl/support.git"
    }
  ]
}
```

```bash
composer require luinuxscl/support
```

2. Ejecuta las migraciones y sincroniza permisos, ayuda y navegación:

```bash
php artisan migrate
php artisan permissions:sync
php artisan help:sync
php artisan navigation:sync
```

> `permissions:sync` concede el permiso `support.manage` al rol `admin`. `root` accede siempre mediante `Gate::before`.

---

## Qué registra el paquete

- **Rutas y menú:** `support.index` (`/support`), `support.show` (`/support/{ticket}`) y `support.attachments.show` (`/support/attachments/{attachment}`). La entrada de menú se autopublica con `can => support.manage`.
- **Permiso:** `support.manage` en `PermissionRegistry`.
- **Canal de contacto:** registra `support` en `ContactRegistry` con el evento `support-open` y el componente Livewire `support.panel`.
- **Indicador:** registra `tickets` (orden `30`) en `IndicatorRegistry` para el centro de operación.
- **Notificaciones:** registra `SupportTicketUpdated` en `NotificationTypeRegistry` sin clave `permission` (comprueba autor o `support.manage` en `url`).
- **Ayuda:** registra `support.feedback`, `support.faq.contact-support`, `support.faq.request-status` y `support.faq.privacy` en `HelpRegistry`.
- **Asistente de IA:** `SupportAssistant` usa `AiGateway` con `application: 'text_assistant'` bajo el gate `use-support-assistant`.

---

## Desarrollo

El paquete se prueba montado sobre un checkout del kit `lnx`:

```bash
composer test
```

`bin/test-host.sh` prepara el host en `~/.cache/lnx-support-host` (sobrescribible con `SUPPORT_HOST_DIR`) usando la referencia `LNX_REF` (`feat/remove-support-from-kit` por defecto) y ejecuta Pint, Larastan (nivel 7) y Pest.
