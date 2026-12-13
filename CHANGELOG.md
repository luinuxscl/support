# Registro de cambios

## [Sin publicar]

### Añadido

- Extracción del sistema de soporte por tickets (`SupportTicket`, `SupportMessage`, `SupportAttachment`, `TicketService`, eventos, notificación, controlador de adjuntos, componentes Livewire `support.index`, `support.panel`, `support.show`, vistas, rutas y migraciones originales).
- Permiso `support.manage` en `PermissionRegistry` (reemplaza `STAFF_ROLES`) y visibilidad de menú mediante `can => support.manage`.
- Registro de `SupportTicketUpdated` en `NotificationTypeRegistry`, guías y FAQ `support.*` en `HelpRegistry`, canal de contacto en `ContactRegistry` e indicador `tickets` (orden 30) en `IndicatorRegistry`.
- Agente `SupportAssistant` / `SupportAssistantAgent` conectado a `AiGateway` (`application: 'text_assistant'`) y gate `use-support-assistant`.
- Traducciones propias en español e inglés (PHP y JSON) y suite de pruebas Pest.
