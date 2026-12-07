<?php

namespace ls\tests\unit\objectpatch;

use ls\tests\TestBaseClass;

use LimeSurvey\ObjectPatch\ObjectPatchException;
use LimeSurvey\ObjectPatch\Op\OpStandard;
use LimeSurvey\ObjectPatch\Patcher;
use LimeSurvey\ObjectPatch\OpHandler\OpHandlerInterface;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;

/**
 * @testdox Patcher
 */
class PatcherTest extends TestBaseClass
{
    // Verifies the Mockery expectations, such as shouldNotReceive(), as assertions of each test
    use MockeryPHPUnitIntegration;

    /**
     * @testdox applyPatch() should execute matched operation
     */
    public function testApplyPatchExecuteMatchedOperation()
    {
        $patch = [
            [
                'entity' => 'person',
                'op' => 'create',
                'id' => 1,
                'props' => ['name' => 'John']
            ]
        ];

        $opHandler = \Mockery::mock(
            OpHandlerInterface::class
        );
        $opHandler->shouldReceive('canHandle')
            ->andReturn(true);
        $opHandler->shouldReceive('handle')
            ->andReturn(true);
        $opHandler->shouldReceive('validateOperation')
            ->andReturn([]);

        $patcher = new Patcher();
        $patcher->addOpHandler($opHandler);
        $returnedData = $patcher->applyPatch($patch);
        $operationsApplied = $returnedData['operationsApplied'];

        $this->assertEquals(1, $operationsApplied);
    }

    /**
     * @testdox applyPatch() throws ObjectPatchException on missing op handler
     */
    public function testApplyPatchThrowsObjectPatchExceptionOnMissingOpHandler()
    {
        $this->expectException(ObjectPatchException::class);

        $patch = [
            [
                'entity' => 'person',
                'op' => 'create',
                'id' => 1,
                'props' => ['name' => 'John']
            ]
        ];

        $patcher = new Patcher();
        $returnedData = $patcher->applyPatch($patch);
        $operationsApplied = $returnedData['operationsApplied'];

        $this->assertEquals(0, $operationsApplied);
    }

    /**
     * @testdox applyPatch() throws ObjectPatchException on missing op
     */
    public function testApplyPatchThrowsObjectPatchExceptionOnMissingOp()
    {
        $this->expectException(ObjectPatchException::class);
        $patch = [
            [
                'entity' => 'person',
                'id' => 1,
                'props' => ['name' => 'John']
            ]
        ];

        $patcher = new Patcher();
        $patcher->applyPatch($patch);
    }

    /**
     * @testdox handleOp() returns the validation errors and doesn't apply an invalid operation
     *
     * @return void
     */
    public function testHandleOpReturnsValidationErrorsWithoutApplying(): void
    {
        $opHandler = \Mockery::mock(OpHandlerInterface::class);
        $opHandler->shouldReceive('canHandle')->andReturn(true);
        $opHandler->shouldReceive('validateOperation')->andReturn(['validationErrors' => ['Invalid']]);
        $opHandler->shouldNotReceive('handle');

        $patcher = new Patcher();
        $patcher->addOpHandler($opHandler);

        $this->assertSame(['validationErrors' => ['Invalid']], $patcher->handleOp($this->personOp()));
    }

    /**
     * @testdox handleOp() returns the handler's result of a valid operation
     *
     * @return void
     */
    public function testHandleOpReturnsTheResultOfAValidOperation(): void
    {
        $opHandler = \Mockery::mock(OpHandlerInterface::class);
        $opHandler->shouldReceive('canHandle')->andReturn(true);
        $opHandler->shouldReceive('validateOperation')->andReturn([]);
        $opHandler->shouldReceive('handle')->once()->andReturn(['id' => 5]);

        $patcher = new Patcher();
        $patcher->addOpHandler($opHandler);

        $this->assertSame(['id' => 5], $patcher->handleOp($this->personOp()));
    }

    /**
     * @testdox handleOp() returns an empty result when the handler returns no array
     *
     * @return void
     */
    public function testHandleOpReturnsAnEmptyResultForANonArrayResult(): void
    {
        $opHandler = \Mockery::mock(OpHandlerInterface::class);
        $opHandler->shouldReceive('canHandle')->andReturn(true);
        $opHandler->shouldReceive('validateOperation')->andReturn([]);
        $opHandler->shouldReceive('handle')->once()->andReturn(true);

        $patcher = new Patcher();
        $patcher->addOpHandler($opHandler);

        $this->assertSame([], $patcher->handleOp($this->personOp()));
    }

    /**
     * An operation that creates a person.
     *
     * @return OpStandard The operation.
     */
    private function personOp(): OpStandard
    {
        return OpStandard::factory('person', 'create', 1, ['name' => 'John'], []);
    }
}
