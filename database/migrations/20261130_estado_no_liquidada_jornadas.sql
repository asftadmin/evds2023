BEGIN;

-- Exclusión contable explícita; no anula la jornada ni modifica reportes cerrados.
INSERT INTO public.jornada_estados (je_codigo, je_nombre, je_estado)
VALUES ('NO_LIQUIDADA', 'No liquidada', 1)
ON CONFLICT (je_codigo) DO NOTHING;

COMMIT;
