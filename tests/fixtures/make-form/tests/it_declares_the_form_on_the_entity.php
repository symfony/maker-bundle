<?php

namespace App\Tests;

use App\Entity\Author;
use App\Entity\Book;
use App\Entity\Library;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;

class GeneratedFormTest extends KernelTestCase
{
    public function testFormDeclaredOnTheEntity()
    {
        $book = new Book();
        // the entity class is the form type
        $form = self::getContainer()->get('test.form.factory')->create(Book::class, $book);

        self::assertSame(['title', 'publishedAt', 'author', 'libraries'], array_keys($form->all()));

        $publishedAt = $form->get('publishedAt')->getConfig();
        self::assertInstanceOf(DateTimeType::class, $publishedAt->getType()->getInnerType());
        self::assertSame('single_text', $publishedAt->getOption('widget'));

        $author = $form->get('author')->getConfig();
        self::assertInstanceOf(EntityType::class, $author->getType()->getInnerType());
        self::assertSame(Author::class, $author->getOption('class'));
        self::assertSame('id', $author->getOption('choice_label'));
        self::assertFalse($author->getOption('multiple'));

        $libraries = $form->get('libraries')->getConfig();
        self::assertInstanceOf(EntityType::class, $libraries->getType()->getInnerType());
        self::assertSame(Library::class, $libraries->getOption('class'));
        self::assertSame('id', $libraries->getOption('choice_label'));
        self::assertTrue($libraries->getOption('multiple'));

        $form->submit(['title' => 'Dune', 'publishedAt' => '1965-08-01T00:00'], false);

        self::assertTrue($form->isSynchronized());
        self::assertSame('Dune', $book->getTitle());
        self::assertEquals(new \DateTimeImmutable('1965-08-01T00:00'), $book->getPublishedAt());
    }
}
