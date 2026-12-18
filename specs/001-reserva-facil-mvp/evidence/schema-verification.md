# Verificação do esquema (T037) — banco `reserva_facil`

Executado via `psql` dentro do contêiner `pgsql`, sem credenciais em comando ou arquivo.

- `current_database()` = `reserva_facil`; extensão `btree_gist` 1.7 instalada.
- Tabelas: `users`, `spaces`, `reservations`, `personal_access_tokens`, `cache`, `cache_locks`, `migrations`.

## users
`id bigint`, `name varchar(255)`, `email varchar(255)` (UNIQUE `users_email_unique`), `password varchar(255)`, `role varchar(20) default 'user'`, `created_at/updated_at timestamptz(6)`. CHECK `users_email_lowercase_check`, `users_role_check` (`user`,`admin`).

## spaces
`id`, `name varchar(255)`, `description text null`, `capacity integer`, `opening_time/closing_time time(0)`, `is_active boolean default true`, `created_at/updated_at timestamptz(6)`. CHECK `spaces_capacity_check` (`capacity > 0`), `spaces_opening_before_closing_check` (`opening_time < closing_time`).

## reservations
`id`, `space_id bigint`, `user_id bigint`, `starts_at/ends_at timestamptz(6)` NOT NULL, `status varchar(20) default 'confirmed'`, `cancelled_at timestamptz(6) null`, `created_at/updated_at timestamptz(6)`.

- FKs: `reservations_space_id_foreign` → `spaces(id)` `ON DELETE RESTRICT`; `reservations_user_id_foreign` → `users(id)` `ON DELETE RESTRICT`.
- CHECK: `reservations_ends_after_starts_check`, `reservations_status_check`, `reservations_cancelled_at_matches_status_check`.
- EXCLUDE: `reservations_no_overlap_exclude` — `EXCLUDE USING gist (space_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&) WHERE (status = 'confirmed')`.
- Índices: `reservations_user_id_starts_at_id_index (user_id, starts_at DESC, id DESC)`, `reservations_space_id_starts_at_index`, `reservations_status_starts_at_index`.

Nenhum registro inserido. Testes de sobreposição real ficam para as tarefas de concorrência/US.
