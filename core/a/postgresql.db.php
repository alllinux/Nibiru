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
 *
 * Security + correctness notes:
 *  - value-carrying paths are parameterized via Postgresql::queryParams (CWE-89);
 *  - table state is keyed per concrete model class (static::class) — the former
 *    single shared static made concurrent models clobber each other's TABLE
 *    config (backport of the evolved surrealm core);
 *  - pkColumn() honors the house convention <table>_id with 'id' kept as the
 *    explicit-mapping and last-resort fallback.
 */
abstract class Db implements IDb
{

    /**
     * @desc class parameters — table config per concrete model class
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
        return self::$table[static::class] ?? ( defined( static::class . '::TABLE' ) ? static::TABLE : array() );
    }

    /**
     * @desc setter for the table constant array
     * @param array $table
     */
    private static function setTable( $table )
    {
        self::$table[static::class] = $table;
    }

    /**
     * @desc physical table name of the concrete model
     * @return string
     */
    protected static function tableName()
    {
        return self::getTable()['table'] ?? '';
    }

    /**
     * @desc physical primary-key column of the concrete model: explicit 'id'
     *       mapping first (legacy tables), then the <table>_id convention,
     *       literal 'id' as last resort.
     * @return string
     */
    protected static function pkColumn()
    {
        $table      = self::getTable();
        $convention = ( $table['table'] ?? '' ) . '_id';
        return $table['fields']['id'] ?? ( $table['fields'][$convention] ?? 'id' );
    }

    /**
     * @desc Selects a rowset by the dataset primary key
     * @param bool $id
     * @return array|mixed
     * @throws \Exception
     */
    public function selectRowsetById($id = false)
    {
        try
        {
            return Postgresql::queryParams( "SELECT * FROM " . self::tableName() . " WHERE " . self::pkColumn() . " = $1;", array( $id ) );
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
            return Postgresql::query("SELECT " . $fields . "FROM " . self::tableName() . ";");
        }
        catch(\Exception $e)
        {
            throw new \Exception(print_r($e, true));
        }

    }

    /**
     * @desc inserts one row and returns its primary-key value (RETURNING) —
     *       race-free replacement for MAX(id)-based id retrieval.
     * @param array $row column => value
     * @return int
     */
    public function insertRowReturningId( array $row )
    {
        $stored = Postgresql::insertArrayIntoTableReturning( self::tableName(), $row );
        return (int)( $stored[self::pkColumn()] ?? 0 );
    }

    /**
     * @desc inserts one row and returns the full stored row (RETURNING *).
     * @param array $row column => value
     * @return array
     */
    public function insertRowReturning( array $row )
    {
        return Postgresql::insertArrayIntoTableReturning( self::tableName(), $row );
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
                $result = Postgresql::query("SELECT " . $fields . ", " . $mfields . " FROM " . self::tableName());
            }
            else
            {
                $result = Postgresql::query("SELECT " . $fields . " FROM " . self::tableName());
            }
        }

        if(!empty($mfields) && empty($fields))
        {
            $result = Postgresql::query("SELECT " . $mfields . " FROM " . self::tableName());
        }
        return $result;
    }

    /**
     * @desc Gets the next dataset ID for insertation, if the dataset should be iterated and not be related to the last insert id because that one is already
     *       present it can also be iterated
     * @deprecated racy (MAX+1 without lock) — prefer insertRowReturningId()
     * @param bool $iterate
     * @return int|mixed|null
     */
    public function nextInsertIndex($iterate = false)
    {
        if(!$iterate)
        {
            $pk  = self::pkColumn();
            $cur = array_shift(Postgresql::query('SELECT MAX(' . $pk . ') AS id FROM ' . self::tableName() . ';'));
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
        return Postgresql::fetchRowInArrayByWhere(self::tableName(), $fieldValue['field'], $fieldValue['value']);
    }

    /**
     * @desc selects only one field from the field value array and returns the result
     * @param array $fieldValue
     * @return array
     */
    public function selectFieldByFieldValue( $fieldValue = array() )
    {
        return Postgresql::queryParams(
            "SELECT " . $fieldValue['field'] . " FROM " . self::tableName() . " WHERE " . $fieldValue['field'] . " = $1;",
            array( $fieldValue['value'] )
        );
    }

    /**
     * @desc deletes all content in the table use with caution
     */
    public function truncateTable()
    {
        Postgresql::query('DELETE FROM ' . self::tableName() . ';');
    }

    /**
     * @desc deletes entry by primary key from the database
     * @param bool $id
     */
    public function deleteEntryById( $id = false )
    {
        if($id)
        {
            Postgresql::queryParams('DELETE FROM ' . self::tableName() . ' WHERE ' . self::pkColumn() . ' = $1;', array( $id ) );
        }
    }

    /**
     * @desc deletes entry by fieldname and value from the database
     * @param array $fieldValue
     */
    public function deleteEntryByFieldValue( $fieldValue = array() )
    {
        if(array_key_exists('field', $fieldValue))
        {
            Postgresql::queryParams("DELETE FROM " . self::tableName() . " WHERE " . $fieldValue["field"] . " = $1;", array( $fieldValue["value"] ) );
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
            $result = Postgresql::query('SELECT * FROM ' . self::tableName() . ' ORDER BY ' . $name . ' ' . $sortfield['order']. ';');
        }
        else
        {
            $result = Postgresql::query('SELECT * FROM ' . self::tableName() . ';');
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
     * @deprecated MAX()-based and racy — prefer insertRowReturningId()
     * @return mixed
     */
    public function getLastInsertID( $sequences = false )
    {

        try
        {
            if(!$sequences)
            {
                $result = Postgresql::query('SELECT MAX(' . self::pkColumn() . ') AS id FROM ' . self::tableName() . ';');
                return array_shift($result)["id"];
            }
            else
            {
                //Limbas sequence abfragen
                $result = Postgresql::query('SELECT last_value AS id FROM seq_' . self::tableName() . '_id ;');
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
        $result = Postgresql::query("SELECT count(*) as sum FROM " . self::tableName() . ";");
        return array_shift($result)['sum'];
    }

    /**
     * @desc returns all columns as an array from the current table
     * @return mixed|void
     */
    public function getAllColumnsAsArray()
    {
        return Postgresql::queryParams(
            "SELECT * FROM information_schema.columns WHERE table_schema = 'public' AND table_name = $1;",
            array( self::tableName() )
        );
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
        $result = Postgresql::fetchRowInArrayByWhere( self::tableName(), $field['field'], $field['value'] );
        return $result[0] ?? null;
    }
}
