<?php
namespace Nibiru;
/**
 * Created by PhpStorm.
 * User: kasdorf
 * Date: 08.12.17
 * Time: 11:52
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
     * @desc fetches one row by the table primary key (was an empty TODO stub);
     *       the pk column is resolved from the catalog, parameterized.
     */
    public static function fetchRowInArrayById($tablename = IPsql::PLACE_TABLE_NAME, $id = IPsql::NO_ID)
    {
        $pk = self::queryParams(
            "SELECT a.attname FROM pg_index i JOIN pg_attribute a ON a.attrelid = i.indrelid AND a.attnum = ANY(i.indkey) WHERE i.indrelid = $1::regclass AND i.indisprimary;",
            array( $tablename )
        );
        if( $pk === array() )
        {
            return array();
        }
        return self::queryParams( "SELECT * FROM " . $tablename . " WHERE " . $pk[0]['attname'] . " = $1;", array( $id ) );
    }

    /**
     * @deprecated SQL injection: the search value is concatenated raw into the
     *             WHERE clause (CWE-89, see docs/advisory-sql-injection.md).
     *             Use queryParams() — parameterized and faster at runtime
     *             (no string assembly, native pg_query_params).
     */
    public static function fetchRowInArrayByWhere($tablename = IPsql::PLACE_TABLE_NAME,
                                                  $column_name = IPsql::PLACE_COLUMN_NAME,
                                                  $parameter_name = IPsql::PLACE_SEARCH_TERM)
    {
        return self::query("SELECT * FROM " . $tablename . " WHERE " . $column_name . "='" . $parameter_name . "';");
    }

    /**
     * @desc returns the last value of the given sequence (was an empty TODO
     *       stub). For insert-and-know-the-id flows prefer
     *       insertArrayIntoTableReturning().
     */
    public static function getLastInsertedID($sequence_name = IPsql::PLACE_TABLE_NAME)
    {
        $result = self::queryParams( "SELECT last_value AS id FROM " . $sequence_name . ";" );
        return $result === array() ? false : $result[0]['id'];
    }

    /**
     * @desc REPAIRED body (flagged for owner sign-off): the previous
     *       implementation could never return a column — it called
     *       pg_query() without a connection, requested field index 1 of a
     *       one-column result (ValueError on PHP 8, false + warning on
     *       PHP 7), iterated pg_fetch_object() over that non-result, and
     *       filtered on FILTER_COLUMN_NAME ("COLUMN_NAME") although
     *       PostgreSQL returns lowercase "column_name" — so every call on
     *       every PHP version yielded an empty array plus warnings. No
     *       caller could ever have succeeded; repairing the body is
     *       therefore compatible by the same proof as
     *       updateFieldValueByWhere.
     */
    public static function fetchTableFieldsAsArray($tablename = IPsql::PLACE_TABLE_NAME)
    {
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
        return self::query("SELECT * FROM " . $tablename . ";");
    }

    /**
     * @desc UPDATE one field by WHERE (optional AND). NOTE: before 1.0.2 this
     *       method could never execute — any call with <=5 args fataled on the
     *       undefined IPsql::PLACE_AND_* defaults, and 7-arg calls failed at
     *       pg_prepare ('?' placeholders; PostgreSQL requires $n). Since no
     *       caller could ever have succeeded, completing it breaks nothing.
     */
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
            if($and_name!=IPsql::PLACE_AND_NAME)
            {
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
        if(array_key_exists(0, $array_name))
        {
            foreach( $array_name as $entry )
            {
                $field_names = array_keys( $entry );
                $numItems = sizeof( $field_names );
                $i = 0;
                $row = " ( ";
                foreach( $field_names as $field )
                {
                    if( ++$i === $numItems )
                    {
                        $row .= $field;
                    }
                    else
                    {
                        $row .= $field . ", ";
                    }
                }
                $i = 0;
                $row .= " ) VALUES ( ";
                foreach ( $entry as $field )
                {
                    if( ++$i === $numItems )
                    {
                        $row .= "'" . $field . "'";
                    }
                    else
                    {
                        $row .= "'" . $field . "', ";
                    }
                }
                $row .= " )";
                $sql = 'INSERT INTO ' . $tablename . $row . ';';
                \pg_exec(parent::getInstance( self::getSettingsSection() )->getConn(), $sql);
            }
        }
        else
        {
            $field_names = array_keys($array_name);
            $numItems = sizeof($field_names);
            $i = 0;
            $row = " ( ";
            foreach( $field_names as $field )
            {
                if( ++$i === $numItems )
                {
                    $row .= $field;
                }
                else
                {
                    $row .= $field . ", ";
                }
            }
            $row .= " ) VALUES ( ";
            $i = 0;
            foreach ( $array_name as $entry )
            {
                if( ++$i === $numItems )
                {
                    $row .= "'" . $entry . "'";
                }
                else
                {
                    $row .= "'" . $entry . "', ";
                }
            }
            $row .= " )";
            $sql = 'INSERT INTO ' . $tablename . $row . ';';

            \pg_exec(parent::getInstance( self::getSettingsSection() )->getConn(), $sql);
        }
    }

    public static function truncateTable($tablename = IPsql::PLACE_TABLE_NAME)
    {
        \pg_exec(parent::getInstance( self::getSettingsSection() )->getConn(), "DELETE FROM " . $tablename . ";");
    }

    /**
     * @desc parameterized query primitive: placeholders $1..$n bound via
     *       pg_query_params, result shape identical to query(). The safe path
     *       for every value-carrying statement — and the primitive module code
     *       should use instead of hand-rolled connections.
     * @param string $sql
     * @param array $params
     * @return array
     * @throws \RuntimeException
     */
    public static function queryParams( $sql = IPsql::PLACE_NO_QUERY, $params = array() )
    {
        foreach( $params as $key => $value )
        {
            if( is_bool( $value ) )
            {
                $params[$key] = $value ? 't' : 'f';
            }
        }
        $conn   = parent::getInstance( self::getSettingsSection() )->getConn();
        $result = \pg_query_params( $conn, $sql, $params );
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
     * @desc inserts one row parameterized and returns the stored row
     *       (RETURNING *) — the race-free, injection-free replacement for
     *       insertArrayIntoTable() + SELECT MAX.
     * @param string $tablename
     * @param array $row column => value
     * @return array the inserted row as associative array
     */
    public static function insertArrayIntoTableReturning( $tablename = IPsql::PLACE_TABLE_NAME, $row = array() )
    {
        $columns      = array();
        $placeholders = array();
        $values       = array();
        $position     = 0;
        foreach( $row as $column => $value )
        {
            $columns[]      = $column;
            $placeholders[] = '$' . ++$position;
            $values[]       = $value;
        }
        $result = self::queryParams(
            'INSERT INTO ' . $tablename . ' ( ' . implode( ', ', $columns ) . ' ) VALUES ( ' . implode( ', ', $placeholders ) . ' ) RETURNING *;',
            $values
        );
        return $result === array() ? array() : $result[0];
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

}
