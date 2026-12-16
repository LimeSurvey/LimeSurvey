<?php

namespace LimeSurvey\Api\Rest\V1\SchemaFactory;

use GoldSpecDigital\ObjectOrientedOAS\Contracts\SchemaContract;
use GoldSpecDigital\ObjectOrientedOAS\Objects\Schema;

class SchemaFactoryExpressionScriptValidationRequest
{
    /**
     * Builds the schema of an ExpressionScript validation request.
     *
     * @param SchemaContract ...$properties additional properties of the request
     * @return Schema the request schema
     */
    public function make(SchemaContract ...$properties): Schema
    {
        return Schema::create()
            ->title('Expression Script validation request')
            ->description('Expression and question context to validate')
            ->type(Schema::TYPE_OBJECT)
            ->required('expression', 'questionId')
            ->properties(
                Schema::string('expression'),
                Schema::integer('questionId'),
                Schema::boolean('dateLimit')
                    ->description('Value of date_min/date_max: a year or YYYY-MM-DD date is also valid, outer braces are not allowed'),
                Schema::boolean('withoutBraces')
                    ->description('Value evaluated as a whole expression, like a validation equation: outer braces are not allowed'),
                ...$properties
            );
    }
}
