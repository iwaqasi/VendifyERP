<?php

namespace Tests\Unit;

use App\Support\Database\SqlCompat;
use PHPUnit\Framework\TestCase;

class SqlCompatTest extends TestCase
{
    /** @test */
    public function date_format_generates_mysql_and_postgresql_expressions(): void
    {
        $this->assertSame(
            "DATE_FORMAT(transaction_date, '%Y-%m-%d')",
            SqlCompat::dateFormat('transaction_date', '%Y-%m-%d', null, false)
        );

        $this->assertSame(
            "TO_CHAR(transaction_date, 'YYYY-MM-DD')",
            SqlCompat::dateFormat('transaction_date', '%Y-%m-%d', null, true)
        );

        $this->assertSame(
            "TO_CHAR(created_at, 'YYYY-MM-DD HH24:MI:SS')",
            SqlCompat::dateFormat('created_at', '%Y-%m-%d %H:%i:%s', null, true)
        );
    }

    /** @test */
    public function group_concat_generates_string_agg_for_postgresql(): void
    {
        $this->assertSame(
            "GROUP_CONCAT(name SEPARATOR ', ')",
            SqlCompat::groupConcat('name', ', ', null, false)
        );

        $this->assertSame(
            "STRING_AGG(CAST(name AS TEXT), ', ')",
            SqlCompat::groupConcat('name', ', ', null, true)
        );
    }

    /** @test */
    public function like_operator_and_coalesce_are_portable(): void
    {
        $this->assertSame('LIKE', SqlCompat::likeOperator(null, false));
        $this->assertSame('ILIKE', SqlCompat::likeOperator(null, true));
        $this->assertSame('COALESCE(tax_amount, 0)', SqlCompat::coalesce('tax_amount', '0'));
    }
}
