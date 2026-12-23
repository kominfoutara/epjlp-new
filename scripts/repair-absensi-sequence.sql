-- Jalankan secara manual hanya setelah backup dan memastikan database target.
-- ALTER SEQUENCE RESTART bersifat transaksional; lock mencegah INSERT serentak
-- saat MAX(id) dihitung. Tidak mengubah baris absensi.
BEGIN;
LOCK TABLE public.absensi IN SHARE ROW EXCLUSIVE MODE;
DO $$
DECLARE
    sequence_name text;
    highest_id bigint;
    sequence_value bigint;
    sequence_called boolean;
    next_id bigint;
BEGIN
    sequence_name := pg_get_serial_sequence('public.absensi', 'id');
    IF sequence_name IS NULL THEN
        RAISE EXCEPTION 'Sequence identity absensi.id tidak ditemukan';
    END IF;

    SELECT COALESCE(MAX(id), 0) INTO highest_id FROM public.absensi;
    EXECUTE format('SELECT last_value, is_called FROM %s', sequence_name)
        INTO sequence_value, sequence_called;
    next_id := GREATEST(highest_id + 1, sequence_value + CASE WHEN sequence_called THEN 1 ELSE 0 END);
    EXECUTE format('ALTER SEQUENCE %s RESTART WITH %s', sequence_name, next_id);
    RAISE NOTICE 'Sequence %: next id % (max absensi id %)', sequence_name, next_id, highest_id;
END $$;
COMMIT;
