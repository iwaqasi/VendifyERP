-- PostgreSQL 17 compatibility functions for legacy MySQL DATE_FORMAT() calls
-- Covers timestamp, timestamptz, date, and text inputs across all VendifyERP reports & modules.

CREATE OR REPLACE FUNCTION public.date_format(ts timestamp without time zone, fmt text)
RETURNS text
LANGUAGE sql
IMMUTABLE STRICT
AS $$
    SELECT to_char(
        ts,
        replace(
            replace(
                replace(
                    replace(
                        replace(
                            replace(
                                replace(
                                    replace(
                                        replace(
                                            replace(
                                                replace(
                                                    replace(
                                                        replace(
                                                            replace(fmt, '%Y', 'YYYY'),
                                                            '%y', 'YY'
                                                        ),
                                                        '%m', 'MM'
                                                    ),
                                                    '%c', 'FMMM'
                                                ),
                                                '%d', 'DD'
                                            ),
                                            '%e', 'FMDD'
                                        ),
                                        '%H', 'HH24'
                                    ),
                                    '%h', 'HH12'
                                ),
                                '%I', 'HH12'
                            ),
                            '%i', 'MI'
                        ),
                        '%s', 'SS'
                    ),
                    '%M', 'FMMonth'
                ),
                '%b', 'Mon'
            ),
            '%W', 'FMDay'
        )
    );
$$;

CREATE OR REPLACE FUNCTION public.date_format(ts timestamp with time zone, fmt text)
RETURNS text
LANGUAGE sql
IMMUTABLE STRICT
AS $$
    SELECT public.date_format(ts::timestamp without time zone, fmt);
$$;

CREATE OR REPLACE FUNCTION public.date_format(d date, fmt text)
RETURNS text
LANGUAGE sql
IMMUTABLE STRICT
AS $$
    SELECT public.date_format(d::timestamp without time zone, fmt);
$$;

CREATE OR REPLACE FUNCTION public.date_format(s text, fmt text)
RETURNS text
LANGUAGE sql
IMMUTABLE STRICT
AS $$
    SELECT public.date_format(s::timestamp without time zone, fmt);
$$;

-- PostgreSQL 17 compatibility functions for legacy MySQL IF(cond, a, b) calls
CREATE OR REPLACE FUNCTION public."if"(cond boolean, true_val anycompatible, false_val anycompatible)
RETURNS anycompatible
LANGUAGE sql
IMMUTABLE
AS $$
    SELECT CASE WHEN cond THEN true_val ELSE false_val END;
$$;

CREATE OR REPLACE FUNCTION public."if"(cond integer, true_val anycompatible, false_val anycompatible)
RETURNS anycompatible
LANGUAGE sql
IMMUTABLE
AS $$
    SELECT CASE WHEN cond IS NOT NULL AND cond <> 0 THEN true_val ELSE false_val END;
$$;

CREATE OR REPLACE FUNCTION public."if"(cond smallint, true_val anycompatible, false_val anycompatible)
RETURNS anycompatible
LANGUAGE sql
IMMUTABLE
AS $$
    SELECT CASE WHEN cond IS NOT NULL AND cond <> 0 THEN true_val ELSE false_val END;
$$;
