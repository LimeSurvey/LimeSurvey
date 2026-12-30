<?php

namespace ls\tests\unit\services\SurveyStatistics\Charts\Questions\Processors;

use LimeSurvey\Models\Services\SurveyStatistics\Charts\Questions\Processors\ResponseAggregateBatch;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

class ResponseAggregateBatchTest extends TestCase
{
    public function testEncryptedValueRequestIsAggregatedAfterDecryption(): void
    {
        $batch = new ResponseAggregateBatch(1);
        $this->setEncryptedFields($batch, ['Q12']);
        $alias = $batch->countValue('Q12', 'Y');
        $request = $this->getRequest($batch, $alias);

        $this->assertTrue($this->invoke($batch, 'requestUsesEncryptedField', [$request]));
        $this->assertSame(2, $this->aggregateValues($batch, ['Y', 'N', 'Y', ''], $request));
    }

    public function testEncryptedRankingJsonIsAggregatedByPosition(): void
    {
        $batch = new ResponseAggregateBatch(1);
        $this->setEncryptedFields($batch, ['Q10']);
        $alias = $batch->countJsonArrayValue('Q10', 1, 'SQ1');
        $request = $this->getRequest($batch, $alias);

        $rows = [
            ['Q10' => '["SQ2","SQ1"]'],
            ['Q10' => '["SQ1","SQ2"]'],
            ['Q10' => ''],
        ];
        $values = array_map(
            fn(array $row) => $this->invoke($batch, 'valueForRequest', [$row, $request]),
            $rows
        );

        $this->assertSame(1, $this->aggregateValues($batch, $values, $request));
    }

    public function testEmptyValueDoesNotCountNullCells(): void
    {
        $batch = new ResponseAggregateBatch(1);
        $valueRequest = $this->getRequest($batch, $batch->countValue('Q12', ''));
        $jsonRequest = $this->getRequest($batch, $batch->countJsonArrayValue('Q13', 0, ''));

        $this->assertSame(1, $this->aggregateValues($batch, [null, ''], $valueRequest));
        $this->assertSame(1, $this->aggregateValues($batch, [null, ''], $jsonRequest));
    }

    public function testNumericEncryptedColumnIsNotTreatedAsJsonPosition(): void
    {
        $batch = new ResponseAggregateBatch(1);
        $this->setEncryptedFields($batch, ['123']);
        $alias = $batch->countValue('123', 'Y');
        $request = $this->getRequest($batch, $alias);

        $this->assertSame(['123'], $this->invoke($batch, 'requestFields', [$request]));
        $this->assertTrue($this->invoke($batch, 'requestUsesEncryptedField', [$request]));
    }

    public function testTextNumericAggregatesUseTheDatabaseNumericPattern(): void
    {
        $batch = new ResponseAggregateBatch(1);
        $textRequest = $this->getRequest($batch, $batch->countNumeric('Q12'));
        $numericRequest = $this->getRequest($batch, $batch->countNumeric('Q13', true));
        $values = ['1', '1e2', '-2.5', 'not a number'];

        $this->assertSame(2, $this->aggregateValues($batch, $values, $textRequest));
        $this->assertSame(3, $this->aggregateValues($batch, $values, $numericRequest));
    }

    public function testNumericTextPatternMatchesDatabaseDriverRules(): void
    {
        $batch = new ResponseAggregateBatch(1);
        $sqlServerPattern = $this->invoke($batch, 'numericPatternForDriver', ['sqlsrv']);
        $defaultPattern = $this->invoke($batch, 'numericPatternForDriver', ['pgsql']);

        $this->assertSame(1, preg_match('/' . $sqlServerPattern . '/', ' +1.5'));
        $this->assertSame(1, preg_match('/' . $sqlServerPattern . '/', '1.'));
        $this->assertSame(1, preg_match('/' . $sqlServerPattern . '/', '1.5 '));
        $this->assertSame(1, preg_match('/' . $sqlServerPattern . '/', '.5'));
        $this->assertSame(0, preg_match('/' . $sqlServerPattern . '/', '.'));
        $this->assertSame(0, preg_match('/' . $sqlServerPattern . '/', '1e2'));
        $this->assertSame(0, preg_match('/' . $defaultPattern . '/', ' +1.5'));
        $this->assertSame(1, preg_match('/' . $defaultPattern . '/', '-1.5'));
    }

    public function testEncryptedNumericAggregatesUseFourDecimalPrecision(): void
    {
        $batch = new ResponseAggregateBatch(1);
        $values = ['1.23456', '2.00004'];

        $sumRequest = $this->getRequest($batch, $batch->sumValues('Q12'));
        $squaresRequest = $this->getRequest($batch, $batch->sumSquares('Q12'));
        $minRequest = $this->getRequest($batch, $batch->minValue('Q12'));
        $maxRequest = $this->getRequest($batch, $batch->maxValue('Q12'));

        $this->assertEqualsWithDelta(3.2346, $this->aggregateValues($batch, $values, $sumRequest), 0.00001);
        $this->assertEqualsWithDelta(1.2346 ** 2 + 2 ** 2, $this->aggregateValues($batch, $values, $squaresRequest), 0.00001);
        $this->assertEqualsWithDelta(1.2346, $this->aggregateValues($batch, $values, $minRequest), 0.00001);
        $this->assertEqualsWithDelta(2, $this->aggregateValues($batch, $values, $maxRequest), 0.00001);
    }

    public function testEncryptedNumericAggregatesTreatEmptyStringAsBlank(): void
    {
        $batch = new ResponseAggregateBatch(1);
        $blankRequest = $this->getRequest($batch, $batch->countBlank('Q12', true));
        $answeredRequest = $this->getRequest($batch, $batch->countNonEmpty('Q12', true));
        $values = ['', '5'];

        $this->assertSame(1, $this->aggregateValues($batch, $values, $blankRequest));
        $this->assertSame(1, $this->aggregateValues($batch, $values, $answeredRequest));
    }

    public function testEncryptedAggregatesApplyGroupedValueWeight(): void
    {
        $batch = new ResponseAggregateBatch(1);
        $request = $this->getRequest($batch, $batch->sumValues('Q12'));

        $this->assertEqualsWithDelta(
            7.5,
            $this->invoke($batch, 'accumulateValue', [0, '2.5', $request, 3]),
            0.00001
        );
    }

    /**
     * Answers that can't be decrypted still count as answered, so answered
     * and blank add up to the total, but they match no option and no number.
     */
    public function testUnreadableEncryptedValuesCountAsAnsweredOnly(): void
    {
        $batch = new ResponseAggregateBatch(1);
        $requests = [
            'nonEmpty' => $this->getRequest($batch, $batch->countNonEmpty('Q12')),
            'blank' => $this->getRequest($batch, $batch->countBlank('Q12')),
            'value' => $this->getRequest($batch, $batch->countValue('Q12', 'Y')),
            'numeric' => $this->getRequest($batch, $batch->countNumeric('Q12')),
            'sum' => $this->getRequest($batch, $batch->sumValues('Q12')),
        ];

        $results = array_map(
            fn(array $request) => $this->invoke($batch, 'accumulateUnreadableValue', [0, $request, 3]),
            $requests
        );

        $this->assertSame(
            ['nonEmpty' => 3, 'blank' => 0, 'value' => 0, 'numeric' => 0, 'sum' => 0],
            $results
        );
    }

    public function testWeightedMedianUsesCumulativeGroupCounts(): void
    {
        $batch = new ResponseAggregateBatch(1);
        $values = [
            ['value' => 10.0, 'weight' => 2],
            ['value' => 2.0, 'weight' => 3],
            ['value' => 20.0, 'weight' => 1],
        ];

        $this->assertSame(6.0, $this->invoke($batch, 'weightedMedian', [$values]));
    }

    public function testAnyNonEmptyRemainsAPlainSqlAggregateForEncryptedFields(): void
    {
        $batch = new ResponseAggregateBatch(1);
        $this->setEncryptedFields($batch, ['Q12']);
        $request = $this->getRequest($batch, $batch->countAnyNonEmpty(['Q12', 'Q13']));

        $this->assertFalse($this->invoke($batch, 'requestUsesEncryptedField', [$request]));
    }

    private function setEncryptedFields(ResponseAggregateBatch $batch, array $fields): void
    {
        $property = new ReflectionProperty(ResponseAggregateBatch::class, 'encryptedFields');
        $property->setValue($batch, array_fill_keys($fields, true));
    }

    private function getRequest(ResponseAggregateBatch $batch, string $alias): array
    {
        $property = new ReflectionProperty(ResponseAggregateBatch::class, 'requests');
        return $property->getValue($batch)[$alias];
    }

    private function invoke(ResponseAggregateBatch $batch, string $method, array $arguments)
    {
        $reflection = new ReflectionMethod(ResponseAggregateBatch::class, $method);
        return $reflection->invokeArgs($batch, $arguments);
    }

    /** @return int|float */
    private function aggregateValues(ResponseAggregateBatch $batch, array $values, array $request)
    {
        $result = $this->invoke($batch, 'initialAggregateValue', [$request]);
        foreach ($values as $value) {
            $result = $this->invoke($batch, 'accumulateValue', [$result, $value, $request]);
        }

        return $this->invoke($batch, 'finalizeAggregateValue', [$result]);
    }
}
