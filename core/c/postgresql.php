<?php
namespace Nibiru;
/**
 * Created by PhpStorm.
 * User: kasdorf
 * Date: 08.12.17
 * Time: 11:52
 *
 * Security note (CWE-89): every value-carrying path in this connector runs
 * through queryParams() / pg_query_params placeholders ($1..$n). Identifiers
 * (table/column names) cannot be parameterized in SQL; they are validated
 * against assertIdentifier() instead — identifiers come from model TABLE
 * constants, never from request input, the guard enforces exactly that.
 */

class Postgresql extends Psql implements IPostgresql
{
    private static $section = false;

    public static function settingsSection( $section = IOdbc::SETTINGS_DATABASE )
    {
        self::$section = $section;
    }

    private static function getSettingsSection()
    {
        return self::$section;
    }

    /**
     * @desc guards SQL identifiers (table/column names) that cannot be bound
     *       as parameters; throws instead of ever interpolating free text.
     * @param string $identifier
     * @return string
     * @throws \InvalidArgumentException
     */
    private static function assertIdentifier( $identifier )
    {
        if( !is_string( $identifier ) || !preg_match( '/^[a-zA-Z_][a-zA-Z0-9_]*$/', $identifier ) )
        {
            throw new \InvalidArgumentException( 'invalid SQL identifier: ' . print_r( $identifier, true ) );
        }
        return $identifier;
    }

    /**
     * @desc coerces PHP values into shapes pg_query_params renders correctly
     *       (bool would otherwise bind as "" for false).
     * @param array $params
     * @return array
     */
    private static function coerceParams( $params = array() )
    {
        foreach( $params as $key => $value )
        {
            if( is_bool( $value ) )
            {
                $params[$key] = $value ? 't' : 'f';
            }
        }
        return $params;
    }

    /**
     * @desc does a plain SQL query on a postgres database, and returns the
     *       result as an array
     * @param string $string
     * @return array
     */
    public static function query($string = IPsql::PLACE_NO_QUERY)
    {
        $all = array();
        $result = \pg_query(parent::getInstance( self::getSettingsSection() )->getConn(), $string);
        while($row=\pg_fetch_object($result))
        {
            $row_values = array();
            $key_values = array();

            foreach($row as $key=>$item)
            {
                $row_values[] = $item;
                $key_values[] = $key;
            }
            $all[] = array_combine($key_values, $row_values);
        }
        return $all;
    }

    /**
     * @desc parameterized query primitive: placeholders $1..$n bound via
     *       pg_query_params, result shape identical to query(). This is the
     *       path every value-carrying connector method uses — and the public
     *       primitive module code should use instead of hand-rolled
     *       connections (the former ShopDb/GastroDb workaround).
     * @param string $sql
     * @param array $params
     * @return array
     * @throws \RuntimeException
     */
    public static function queryParams( $sql = IPsql::PLACE_NO_QUERY, $params = array() )
    {
        $conn   = parent::getInstance( self::getSettingsSection() )->getConn();
        $result = \pg_query_params( $conn, $sql, self::coerceParams( $params ) );
        if( $result === false )
        {
            throw new \RuntimeException( 'queryParams failed: ' . \pg_last_error( $conn ) );
        }
        $all = array();
        while( $row = \pg_fetch_assoc( $result ) )
        {
            $all[] = $row;
        }
        return $all;
    }

    /**
     * @desc fetches one row by the table primary key (was TODO); the column
     *       is resolved from information_schema so the method works with any
     *       primary-key naming.
     */
    public static function fetchRowInArrayById($tablename = IPsql::PLACE_TABLE_NAME, $id = IPsql::NO_ID)
    {
        self::assertIdentifier( $tablename );
        $pk = self::queryParams(
            "SELECT a.attname FROM pg_index i JOIN pg_attribute a ON a.attrelid = i.indrelid AND a.attnum = ANY(i.indkey) WHERE i.indrelid = $1::regclass AND i.indisprimary;",
            array( $tablename )
        );
        if( $pk === array() )
        {
            return array();
        }
        $column = self::assertIdentifier( $pk[0]['attname'] );
        return self::queryParams( "SELECT * FROM " . $tablename . " WHERE " . $column . " = $1;", array( $id ) );
    }

    public static function fetchRowInArrayByWhere($tablename = IPsql::PLACE_TABLE_NAME,
                                                  $column_name = IPsql::PLACE_COLUMN_NAME,
                                                  $parameter_name = IPsql::PLACE_SEARCH_TERM)
    {
        self::assertIdentifier( $tablename );
        self::assertIdentifier( $column_name );
        return self::queryParams( "SELECT * FROM " . $tablename . " WHERE " . $column_name . " = $1;", array( $parameter_name ) );
    }

    /**
     * @desc returns the last value of the given sequence (was TODO). For
     *       insert-and-know-the-id flows prefer insertArrayIntoTableReturning.
     */
    public static function getLastInsertedID($sequence_name = IPsql::PLACE_TABLE_NAME)
    {
        self::assertIdentifier( $sequence_name );
        $result = self::queryParams( "SELECT last_value AS id FROM " . $sequence_name . ";" );
        return $result === array() ? false : $result[0]['id'];
    }

    public static function fetchTableFieldsAsArray($tablename = IPsql::PLACE_TABLE_NAME)
    {
        self::assertIdentifier( $tablename );
        $columns = array();
        $result  = self::queryParams(
            "SELECT column_name FROM information_schema.columns WHERE table_schema = 'public' AND table_name = $1;",
            array( $tablename )
        );
        foreach( $result as $row )
        {
            $columns[] = $row['column_name'];
        }
        return $columns;
    }

    public static function fetchTableAsArray($tablename = IPsql::PLACE_TABLE_NAME)
    {
        self::assertIdentifier( $tablename );
        return self::query("SELECT * FROM " . $tablename . ";");
    }

    public static function updateFieldValueByWhere( $tablename = IPsql::PLACE_TABLE_NAME,
                                                    $field_name = IPsql::PLACE_FIELD_NAME,
                                                    $field_value = IPsql::PLACE_FIELD_VALUE,
                                                    $where_name = IPsql::PLACE_WHERE_NAME,
                                                    $where_value = IPsql::PLACE_WHERE_VALUE,
                                                    $and_name = IPsql::PLACE_AND_NAME,
                                                    $and_value = IPsql::PLACE_AND_VALUE )
    {
        if(is_string($field_name))
        {
            self::assertIdentifier( $tablename );
            self::assertIdentifier( $field_name );
            self::assertIdentifier( $where_name );
            if($and_name!=IPsql::PLACE_AND_NAME)
            {
                self::assertIdentifier( $and_name );
                self::queryParams(
                    'UPDATE ' . $tablename . ' SET ' . $field_name . ' = $1 WHERE ' . $where_name . ' = $2 AND ' . $and_name . ' = $3;',
                    array( $field_value, $where_value, $and_value )
                );
            }
            else
            {
                self::queryParams(
                    'UPDATE ' . $tablename . ' SET ' . $field_name . ' = $1 WHERE ' . $where_name . ' = $2;',
                    array( $field_value, $where_value )
                );
            }
        }
    }

    public static function insertArrayIntoTable($tablename = IPsql::PLACE_TABLE_NAME,
                                                $array_name = IPsql::PLACE_ARRAY_NAME,
                                                $encrypted = IPsql::PLACE_DES_ENCRYPT)
    {
        self::assertIdentifier( $tablename );
        if(array_key_exists(0, $array_name))
        {
            foreach( $array_name as $entry )
            {
                self::insertSingleRow( $tablename, $entry );
            }
        }
        else
        {
            self::insertSingleRow( $tablename, $array_name );
        }
    }

    /**
     * @desc inserts one row and returns the stored row (RETURNING *) — the
     *       race-free replacement for SELECT MAX based id retrieval.
     * @param string $tablename
     * @param array $row
     * @return array the inserted row as associative array
     */
    public static function insertArrayIntoTableReturning( $tablename = IPsql::PLACE_TABLE_NAME, $row = array() )
    {
        self::assertIdentifier( $tablename );
        $result = self::insertSingleRow( $tablename, $row, true );
        return $result === array() ? array() : $result[0];
    }

    /**
     * @desc shared parameterized INSERT builder for both public insert paths.
     * @param string $tablename  validated by the callers
     * @param array  $row        column => value
     * @param bool   $returning  append RETURNING *
     * @return array
     */
    private static function insertSingleRow( $tablename, $row, $returning = false )
    {
        $columns      = array();
        $placeholders = array();
        $values       = array();
        $position     = 0;
        foreach( $row as $column => $value )
        {
            $columns[]      = self::assertIdentifier( $column );
            $placeholders[] = '$' . ++$position;
            $values[]       = $value;
        }
        $sql = 'INSERT INTO ' . $tablename
             . ' ( ' . implode( ', ', $columns ) . ' ) VALUES ( ' . implode( ', ', $placeholders ) . ' )'
             . ( $returning ? ' RETURNING *' : '' ) . ';';
        return self::queryParams( $sql, $values );
    }

    /**
     * @desc opens a transaction on the connector connection. The connection is
     *       a process-wide singleton (Psql::getInstance), so the bracket spans
     *       every model used in the request.
     */
    public static function begin()
    {
        self::query( 'BEGIN;' );
    }

    public static function commit()
    {
        self::query( 'COMMIT;' );
    }

    public static function rollback()
    {
        self::query( 'ROLLBACK;' );
    }

    public static function truncateTable($tablename = IPsql::PLACE_TABLE_NAME)
    {
        self::assertIdentifier( $tablename );
        \pg_exec(parent::getInstance( self::getSettingsSection() )->getConn(), "DELETE FROM " . $tablename . ";");
    }

}
