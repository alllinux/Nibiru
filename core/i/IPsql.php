<?php
namespace Nibiru;
/**
 * Created by PhpStorm.
 * User: kasdorf
 * Date: 08.12.17
 * Time: 11:05
 */

interface IPsql extends IMysql
{
    const PLACE_READONLY        = "readonly";
    const FILTER_COLUMN_NAME    = "COLUMN_NAME";

    /**
     * @desc sentinel defaults referenced by the Postgresql connector; completing
     *       the PLACE_* family defined in IMysql (updateFieldValueByWhere was
     *       fatal before: undefined constant at call time).
     */
    const PLACE_FIELD_VALUE     = "NO FIELD VALUE";
    const PLACE_WHERE_NAME      = "NO WHERE NAME";
    const PLACE_AND_NAME        = "NO AND NAME";
    const PLACE_AND_VALUE       = "NO AND VALUE";
}