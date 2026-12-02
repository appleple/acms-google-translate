<?php

declare(strict_types=1);

namespace Acms\Plugins\GoogleTranslate\Tests\Unit\Contracts;

use Acms\Plugins\GoogleTranslate\Contracts\Model;
use Acms\TestingFramework\TestCase;
use PHPUnit\Framework\Attributes\Test;

class ModelTest extends TestCase
{
    private function makeModel(): Model
    {
        return new class extends Model {
            public string $secret = 'hidden';

            protected function getColumns()
            {
                return ['id', 'title'];
            }

            public function init(): void
            {
            }

            /**
             * @param array<mixed, mixed> $item
             */
            public function load($item): void
            {
            }

            public function save(): void
            {
            }

            public function delete(): void
            {
            }

            public function getUpper(): string
            {
                return 'GETTER';
            }

            public function setLabel(string $value): void
            {
                $this->stored = strtoupper($value);
            }
        };
    }

    #[Test]
    public function construct_カラムをnullで初期化する(): void
    {
        $model = $this->makeModel();

        $this->assertSame(['id', 'title'], $model->columns);
        $this->assertNull($model->id);
    }

    #[Test]
    public function get_getterがあればgetterの値を返す(): void
    {
        $this->assertSame('GETTER', $this->makeModel()->upper);
    }

    #[Test]
    public function get_存在しないプロパティは例外にする(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Property "nothing" does not exist.');

        $this->makeModel()->nothing;
    }

    #[Test]
    public function set_setterがあればsetterを通す(): void
    {
        $model = $this->makeModel();
        $model->label = 'abc';

        $this->assertSame('ABC', $model->stored);
    }

    #[Test]
    public function set_setterが無ければそのまま代入する(): void
    {
        $model = $this->makeModel();
        $model->id = 5;

        $this->assertSame(5, $model->id);
    }

    #[Test]
    public function find_派生クラスが実装していなければ例外にする(): void
    {
        $this->expectException(\RuntimeException::class);

        Model::find(1);
    }
}
