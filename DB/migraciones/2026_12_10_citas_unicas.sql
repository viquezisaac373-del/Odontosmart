-- OdontoSmart: migración para proteger reservas simultáneas.
-- IMPORTANTE: hacer copia de seguridad con phpMyAdmin antes de ejecutar.
-- Ejecutar una sola vez en la base odontosmart_db.
-- Si existen citas activas duplicadas para un mismo odontólogo, fecha y hora,
-- esta migración fallará sin eliminar datos. Resolver duplicados manualmente primero.
--
-- Las citas canceladas pueden reutilizar su horario.
ALTER TABLE citas
    ADD COLUMN slot_activo TINYINT
        GENERATED ALWAYS AS (
            CASE WHEN estado IN ('pendiente','confirmada','atendida')
                 THEN 1 ELSE NULL END
        ) STORED,
    ADD UNIQUE KEY uk_cita_odontologo_slot_activo (id_odontologo, fecha_cita, slot_activo);
