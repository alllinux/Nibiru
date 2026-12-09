<?php

namespace Nibiru\Adapter\Postgresql;

use Nibiru\Postgresql;
use Nibiru\Factory;
use Nibiru\Adapter\IDb;
/**
 * Created by PhpStorm.
 * User: kasdorf
 * Date: 17.01.18
 * Time: 09:01
 */
abstract class Db implements IDb
{

    /**
     * @desc class parameters
     */
    private static $table = array();
    private $_multithreatCount = 0;
    private $_nextIndex = NULL;

    /**
     * @desc load the table array from the model in order to have the correct fields and the correct table name
     * @param array $tableArray
     */
    protected static function initTable( $tableArray = array() )
    {
        self::setTable( $tableArray );
    }

    /**
     * @desc getter for the table constant array
     * @return array
     */
    private static function getTable()
    {
        return self::$table;
    }

    /**
     * @desc setter for the table constant array
     * @param array $table
     */
    private static function setTable( $table )
    {
        self::$table = $table;
    }

    /**
     * @desc Selects a rowset by the dataset id
     * @param bool $id
     * @return array|mixed
     * @throws \Exception
     */
    /**
     * @deprecated SQL injection ($id concatenated) and hardwired to the
     *             'id' column mapping. Use selectDatasetByFieldWhere() with an
     *             explicit pk field — parameterized, convention-agnostic.
     */
    public function selectRowsetById($id = false)
    {
        try
        {
            return Postgresql::query("SELECT * FROM " . self::getTable()['table'] . " WHERE " . self::getTable()['fields']['id'] . " = " . $id . ";" );
        }
        catch (\Exception $e)
        {
            throw new \Exception(print_r($e, true));
        }
    }

    /**
     * @desc Selects a columnlist by a given field array from the current selected table
     * @param array $fieldarray
     * @return array
     * @throws \Exception
     */
    public function selectColumnByFieldArray( $fieldarray = array() )
    {
        try
        {
            $numItems = count($fieldarray);
            $i=0;
            $fields = "";
            foreach($fieldarray as $key=>$field)
            {
                if(++$i === $numItems)
                {
                    $fields .= $field . " ";
                }
                else
                {
                    $fields .= $field . ", ";
                }
            }
            return Postgresql::query("SELECT " . $fields . "FROM " . self::getTable()['table'] . ";");
        }
        catch(\Exception $e)
        {
            throw new \Exception(print_r($e, true));
        }

    }

    public function insertRowsetById($rowset = array(), $id = false)
    {
        // TODO: Implement insertRowsetById() method.
    }

    /**
     * @desc Selects a Field by max value, or multiple fields by max value, same with min fields.
     *       Both can be combined.
     * @param string|array $min
     * @param string|array $max
     * @return array|mixed
     */
    public function selectDatasetByMinMax($min = false, $max = false)
    {
        if($min)
        {
            $fields = "";
            if(is_array($min))
            {
                $numItems = count($min);
                $i = 0;
                foreach ($min as $key=>$item)
                {
                    if(++$i === $numItems)
                    {
                        $fields .= "MIN(" . $item .") as min_" .$item . " ";
                    }
                    else
                    {
                        $fields .= "MIN(" . $item .") as min_".$item.", ";
                    }
                }
            }
            else
            {
                $fields .= "MIN(".$min.") as min_" . $min . " ";
            }
        }
        if($max)
        {
            $mfields = "";
            if(is_array($max))
            {
                $numItems = count($max);
                $y = 0;
                foreach ($max as $key=>$item)
                {
                    if(++$y === $numItems)
                    {
                        $mfields .= "MAX(" . $item .") as max_" .$item . " ";
                    }
                    else
                    {
                        $mfields .= "MAX(" . $item .") as max_".$item.", ";
                    }
                }
            }
            else
            {
                $mfields .= "MAX(".$max.") as max_" . $max . " ";
            }
        }
        if(!empty($fields))
        {
            if(!empty($mfields))
            {
                $result = Postgresql::query("SELECT " . $fields . ", " . $mfields . " FROM " . self::getTable()['table']);
            }
            else
            {
                $result = Postgresql::query("SELECT " . $fields . " FROM " . self::getTable()['table']);
            }
        }

        if(!empty($mfields) && empty($fields))
        {
            $result = Postgresql::query("SELECT " . $mfields . " FROM " . self::getTable()['table']);
        }
        return $result;
    }

    /**
     * @desc Gets the next dataset ID for insertation, if the dataset should be iterated and not be related to the last insert id because that one is already
     *       present it can also be iterated
     * @param bool $iterate
     * @return int|mixed|null
     */
    /**
     * @deprecated racy (MAX+1 without lock, assumes 'id' column). Use
     *             insertRowReturningId() — atomic RETURNING, faster (one
     *             round trip instead of two).
     */
    public function nextInsertIndex($iterate = false)
    {
        if(!$iterate)
        {
            $result = Postgresql::query('SELECT MAX(id) AS id FROM ' . self::getTable()['table'] . ';');
            $cur = array_shift($result);
            if(empty(array_filter($cur)))
            {
                $cur["id"] = 1;
            }
            else
            {
                $cur["id"]++;
            }
            $this->_nextIndex = $cur["id"];
        }
        else
        {
            $this->_nextIndex++;
        }
        return $this->_nextIndex;
    }

    /**
     * @desc returns the rowset by the selected field and value array
     * @param array $fieldValue
     * @return array|mixed
     */
    public function selectRowsetByFieldValue( $fieldValue = array() )
    {
        return Postgresql::fetchRowInArrayByWhere(self::getTable()['table'], $fieldValue['field'], $fieldValue['value']);
    }

    /**
     * @desc selects only one field from the field value array and returns the result
     * @param array $fieldValue
     * @return array
     */
    /**
     * @deprecated SQL injection (value concatenated, CWE-89). Use
     *             selectDatasetByFieldWhere() — parameterized.
     */
    public function selectFieldByFieldValue( $fieldValue = array() )
    {
        return Postgresql::query("SELECT " . $fieldValue['field'] . " FROM " . self::getTable()['table'] . " WHERE " . $fieldValue['field'] . " = '" . $fieldValue['value'] . "';");
    }

    /**
     * @desc deletes all content in the table use with caution
     */
    public function truncateTable()
    {
        Postgresql::query('DELETE FROM ' . self::getTable()['table'] . ';');
    }

    /**
     * @desc deletes entry by ID from the database
     * @param bool $id
     */
    /**
     * @deprecated SQL injection ($id concatenated) and hardwired WHERE id.
     *             Use deleteEntryByFieldWhere() — parameterized, explicit pk.
     */
    public function deleteEntryById( $id = false )
    {
        if($id)
        {
            Postgresql::query('DELETE FROM ' . self::getTable()['table'] . ' WHERE id = ' . $id . ';' );
        }
    }

    /**
     * @desc deletes entry by fieldname and value from the database
     * @param array $fieldValue
     */
    /**
     * @deprecated SQL injection (value concatenated, CWE-89). Use
     *             deleteEntryByFieldWhere() — parameterized.
     */
    public function deleteEntryByFieldValue( $fieldValue = array() )
    {
        if(array_key_exists('field', $fieldValue))
        {
            Postgresql::query("DELETE FROM " . self::getTable()['table'] . " WHERE " . $fieldValue["field"] . " = '" . $fieldValue["value"] . "'" );
        }
    }

    /**
     * @desc Loads the complete Table to an array, only use for small tables, otherwise load the table with its limits.
     * @param array $sortfield['name'], $sortfield['order'], or as in the followin example:
     *       q
     * @return array
     */
    public function loadTableToArray( $sortfield = array() )
    {
        if(sizeof($sortfield)>0)
        {
            $name = implode(', ', $sortfield['name']);
            $result = Postgresql::query('SELECT * FROM ' . self::getTable()['table'] . ' ORDER BY ' . $name . ' ' . $sortfield['order']. ';');
        }
        else
        {
            $result = Postgresql::query('SELECT * FROM ' . self::getTable()['table'] . ';');
        }
        return $result;
    }

    public function loadMultithreadCount()
    {
        if( $this->_multithreatCount < Postgresql::getInstance()->getMultithreading() )
        {
            $this->_multithreatCount++;
        }
        else
        {
            $this->_multithreatCount = 0;
        }
        return $this->_multithreatCount;
    }

    /**
     * @desc returns the last inserted id from the corresponding table Model
     * @return mixed
     */
    /**
     * @deprecated MAX()-based and racy. Use insertRowReturningId()/
     *             insertRowReturning() — atomic RETURNING.
     */
    public function getLastInsertID( $sequences = false )
    {

        try
        {
            if(!$sequences)
            {
                $result = Postgresql::query('SELECT MAX(id) AS id FROM ' . self::getTable()['table'] . ';');
                return array_shift($result)["id"];
            }
            else
            {
                //Limbas sequence abfragen
                Postgresql::query('SELECT last_value AS id FROM seq_' . self::getTable()['table'] . '_id ;');
                return array_shift($result)["id"];
            }
        }
        catch (\Exception $e)
        {
            throw new \Exception(print_r($e, true));
        }
    }

    /**
     * @desc gets the row count of a table
     * @return mixed
     */
    public function insertedRowCount()
    {
        $result = Postgresql::query("SELECT count(*) as sum FROM " . self::getTable()['table'] . ";");
        return array_shift($result)['sum'];
    }

    /**
     * @desc returns all columns as an array from the current table
     * @return mixed|void
     */
    public function getAllColumnsAsArray()
    {
        $result = Postgresql::query("SELECT * FROM information_schema.columns WHERE table_schema = 'public' AND table_name   = '" . self::getTable()['table'] . "';");
        return $result;
    }

    public function loadPasswordByUsername( $user_name = false )
    {
        //TODO: Implement the postgress query
    }

    /**
     * @desc select a row by the selected fieldset ( field and where value )
     * @param array $field
     * @return mixed
     */
    public function selectRowByFieldWhere( $field = array() )
    {
        //TODO: Implement the posgtes query
        //return Pdo::fetchRowInArrayByWhere(self::$table['table'], $field['field'], $field['value']);
    }
    /**
     * @desc physical table name of the concrete model (reads the TABLE config
     *       set via initTable).
     * @return string
     */
    protected static function tableName()
    {
        return self::getTable()['table'] ?? '';
    }

    /**
     * @desc physical primary-key column: explicit 'id' mapping, literal 'id'
     *       fallback. PK naming conventions are runtime policy — adapt in the
     *       module or plugin layer; this protected method is the override
     *       point.
     * @return string
     */
    protected static function pkColumn()
    {
        return self::getTable()['fields']['id'] ?? 'id';
    }

    /**
     * @desc missing IDb implementation: loads the full table, parameterless.
     */
    public function loadTableAsArray()
    {
        return Postgresql::fetchTableAsArray( static::tableName() );
    }

    /**
     * @desc missing IDb implementation: rowset by explicit field = value,
     *       value parameterized. The safe read primitive for models.
     * @param array $fieldWhere ['field' => column, 'value' => value]
     * @param false $sortOrder accepted for IDb compatibility (not applied)
     */
    public function selectDatasetByFieldWhere( $fieldWhere = array(), $sortOrder = false )
    {
        return Postgresql::queryParams(
            "SELECT * FROM " . static::tableName() . " WHERE " . $fieldWhere['field'] . " = $1;",
            array( $fieldWhere['value'] )
        );
    }

    /**
     * @desc parameterized delete by explicit field = value — the safe
     *       counterpart of the deprecated delete methods.
     * @param array $fieldWhere ['field' => column, 'value' => value]
     */
    public function deleteEntryByFieldWhere( $fieldWhere = array() )
    {
        Postgresql::queryParams(
            "DELETE FROM " . static::tableName() . " WHERE " . $fieldWhere['field'] . " = $1;",
            array( $fieldWhere['value'] )
        );
    }

    /**
     * @desc missing IDb implementation: single row by field = value,
     *       parameterized (was a TODO stub).
     * @param array $field ['field' => column, 'value' => value]
     */
    public function selectRowByFieldWhereParams( $field = array() )
    {
        $result = $this->selectDatasetByFieldWhere( $field );
        return $result[0] ?? null;
    }

    /**
     * @desc inserts one row parameterized and returns its primary-key value
     *       (RETURNING) — race-free replacement for the MAX(id) idiom.
     * @param array $row column => value
     * @return int
     */
    public function insertRowReturningId( array $row )
    {
        $stored = Postgresql::insertArrayIntoTableReturning( static::tableName(), $row );
        return (int)( $stored[static::pkColumn()] ?? 0 );
    }

    /**
     * @desc inserts one row parameterized and returns the full stored row
     *       (RETURNING *).
     * @param array $row column => value
     * @return array
     */
    public function insertRowReturning( array $row )
    {
        return Postgresql::insertArrayIntoTableReturning( static::tableName(), $row );
    }

    /**
     * @desc opens a transaction; the connector connection is a process-wide
     *       singleton, so the bracket covers every model in the request.
     */
    public function beginTransaction()
    {
        Postgresql::begin();
    }

    public function commit()
    {
        Postgresql::commit();
    }

    public function rollback()
    {
        Postgresql::rollback();
    }

    /**
     * @desc IDb — updates one row by its primary key. Column names are
     *       whitelisted against the generated model's field list, values
     *       are parameterized (pg_query_params). Completes the interface:
     *       without this method no concrete model class could extend this
     *       adapter at all (abstract-method fatal at class load).
     * @param array  $rowData   column => value
     * @param int    $id        primary key value
     * @param string $encrypted accepted for IDb/MySQL-adapter signature
     *                          compatibility; PostgreSQL has no built-in
     *                          ENCRYPT() and core assumes no pgcrypto —
     *                          hash app-side before calling.
     * @return bool
     */
    public function updateRowById( array $rowData, int $id, string $encrypted = "" ): bool
    {
        $fields = self::getTable()['fields'];
        $set    = array();
        $params = array();
        $n      = 1;
        foreach( $rowData as $column => $value )
        {
            if( !in_array( $column, $fields, true ) )
            {
                throw new \InvalidArgumentException("FATAL ERROR in main CORE updateRowById: Invalid column name: {$column}");
            }
            $set[]    = $column . ' = $' . $n++;
            $params[] = $value;
        }
        if( empty( $set ) )
        {
            return false;
        }
        $params[] = $id;
        Postgresql::queryParams(
            'UPDATE ' . static::tableName() . ' SET ' . implode( ', ', $set ) . ' WHERE ' . static::pkColumn() . ' = $' . $n,
            $params
        );
        return true;
    }

    /**
     * @desc IDb — updates one column filtered by another column, values
     *       parameterized; both column names whitelisted against the
     *       generated model's field list. Completes the interface (see
     *       updateRowById).
     * @param bool|string $wherefield
     * @param bool|string|int $wherevalue
     * @param bool|string $rowfield
     * @param bool|string|int $rowvalue
     * @return bool
     */
    public function updateRowByFieldWhere( $wherefield = false, $wherevalue = false, $rowfield = false, $rowvalue = false ): bool
    {
        $fields = self::getTable()['fields'];
        if( !in_array( $wherefield, $fields, true ) || !in_array( $rowfield, $fields, true ) )
        {
            throw new \InvalidArgumentException("FATAL ERROR in main CORE updateRowByFieldWhere: Invalid column name");
        }
        Postgresql::queryParams(
            'UPDATE ' . static::tableName() . ' SET ' . $rowfield . ' = $1 WHERE ' . $wherefield . ' = $2',
            array( $rowvalue, $wherevalue )
        );
        return true;
    }

    /**
     * @desc IDb — last primary key value of the table. Completes the
     *       interface (see updateRowById). Like the sibling
     *       getLastInsertID() this is MAX(pk)-based and therefore racy
     *       under concurrent writers — prefer insertRowReturningId()
     *       which reads the value from the INSERT itself.
     * @return mixed
     */
    public function lastInsertId()
    {
        $result = Postgresql::queryParams(
            'SELECT MAX(' . static::pkColumn() . ') AS id FROM ' . static::tableName(),
            array()
        );
        return array_shift( $result )['id'];
    }

    /**
     * @desc IDb — inserts one associative row (column => value) or a
     *       list of such rows, parameterized; column names whitelisted
     *       against the generated model's field list. Completes the
     *       interface (see updateRowById). Prefer insertRowReturning()
     *       when the generated primary key is needed.
     * @param array $dataset column => value, or a list of such arrays
     * @return bool
     */
    public function insertArrayIntoTable( $dataset = array() ): bool
    {
        if( empty( $dataset ) )
        {
            return false;
        }
        $rows   = array_is_list( $dataset ) ? $dataset : array( $dataset );
        $fields = self::getTable()['fields'];
        foreach( $rows as $row )
        {
            $columns = array();
            $places  = array();
            $params  = array();
            $n       = 1;
            foreach( $row as $column => $value )
            {
                if( !in_array( $column, $fields, true ) )
                {
                    throw new \InvalidArgumentException("FATAL ERROR in main CORE insertArrayIntoTable: Invalid column name: {$column}");
                }
                $columns[] = $column;
                $places[]  = '$' . $n++;
                $params[]  = $value;
            }
            Postgresql::queryParams(
                'INSERT INTO ' . static::tableName() . ' (' . implode( ', ', $columns ) . ') VALUES (' . implode( ', ', $places ) . ')',
                $params
            );
        }
        return true;
    }

    /**
     * @desc IDb (since v1.0.1) — deletes one row by its primary key,
     *       parameterized; pk resolved via pkColumn(). Mirrors the MySQL
     *       adapter's deleteRowById validation shape.
     * @param int $id
     * @return bool
     */
    public function deleteRowById( int $id = 0 ): bool
    {
        if( $id <= 0 )
        {
            throw new \InvalidArgumentException("FATAL ERROR in main CORE deleteRowById: Invalid ID value. Must be a positive number.");
        }
        Postgresql::queryParams(
            'DELETE FROM ' . static::tableName() . ' WHERE ' . static::pkColumn() . ' = $1',
            array( $id )
        );
        return true;
    }

}
