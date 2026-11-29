# Diagrama de datos de usuarios

Este diagrama muestra el esquema vigente de usuarios y sus relaciones directas. El [DER anterior](DER.jpeg) conserva la vista histórica del resto del inventario.

```mermaid
erDiagram
    roles o|--o{ usuarios : asigna
    usuarios ||--o{ movimientos : registra
    usuarios ||--o{ auditorias : ejecuta
    usuarios ||..o{ personal_access_tokens : autentica

    roles {
        bigint id PK
        string nombre UK
    }
    usuarios {
        bigint id PK
        bigint rol_id FK "Nullable para cuentas anteriores"
        string nombre "Nombre completo"
        string correo_institucional UK "Nullable para cuentas anteriores"
        string cargo "Nullable para cuentas anteriores"
        string telefono "Opcional"
        string id_colaborador UK "Generado por el backend"
        string password "Hash"
        boolean activo
        timestamp created_at
        timestamp updated_at
    }
    movimientos {
        bigint id PK
        bigint usuario FK
    }
    auditorias {
        bigint id PK
        bigint usuario FK
    }
    personal_access_tokens {
        bigint id PK
        string tokenable_type
        bigint tokenable_id
    }
```

La relación con Sanctum es polimórfica. Las restricciones de los campos y el contrato de login se describen en la [guía del backend](BACKEND.md#perfil-y-login-de-usuarios-madu-5).
