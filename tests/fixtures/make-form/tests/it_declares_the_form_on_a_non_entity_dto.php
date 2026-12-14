<?php

namespace App\Tests;

use App\Form\Data\TaskData;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class GeneratedFormTest extends KernelTestCase
{
    public function testFormDeclaredOnTheDto()
    {
        // the DTO class is the form type
        $form = self::getContainer()->get('test.form.factory')->create(TaskData::class);
        $form->submit(['task' => 'Write the tests', 'dueDate' => 'Tomorrow']);

        self::assertTrue($form->isSynchronized());

        $task = $form->getData();
        self::assertInstanceOf(TaskData::class, $task);
        self::assertSame('Write the tests', $task->task);
        self::assertSame('Tomorrow', $task->dueDate);
    }
}
