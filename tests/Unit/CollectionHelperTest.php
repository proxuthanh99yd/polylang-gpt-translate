<?php
/**
 * Unit Tests for PLGT_Collection_Helper
 * 
 * @package PolylangGPTTranslate
 * @group Unit
 */

use PHPUnit\Framework\TestCase;
use PLGT\PLGT_Collection_Helper as Collection;

class CollectionHelperTest extends TestCase
{
    /**
     * Test collect method creates a collection
     */
    public function testCollect()
    {
        $array = [1, 2, 3];
        $collection = Collection::collect($array);
        
        // Collection::collect() returns Illuminate\Support\Collection, not PLGT_Collection_Helper
        $this->assertInstanceOf(\Illuminate\Support\Collection::class, $collection);
        $this->assertEquals($array, $collection->all());
    }

    /**
     * Test filter method
     */
    public function testFilter()
    {
        $array = [1, 2, 3, 4, 5];
        $filtered = Collection::collect($array)
            ->filter(function ($item) {
                return $item > 3;
            })
            ->values() // Reset keys to 0, 1, 2...
            ->all();
        
        $this->assertEquals([4, 5], $filtered);
    }

    /**
     * Test map method
     */
    public function testMap()
    {
        $array = [1, 2, 3];
        $mapped = Collection::collect($array)
            ->map(function ($item) {
                return $item * 2;
            })
            ->all();
        
        $this->assertEquals([2, 4, 6], $mapped);
    }

    /**
     * Test each method
     */
    public function testEach()
    {
        $array = [1, 2, 3];
        $sum = 0;
        
        Collection::collect($array)
            ->each(function ($item) use (&$sum) {
                $sum += $item;
            });
        
        $this->assertEquals(6, $sum);
    }

    /**
     * Test values method
     */
    public function testValues()
    {
        $array = ['a' => 1, 'b' => 2, 'c' => 3];
        $values = Collection::collect($array)
            ->values()
            ->all();
        
        $this->assertEquals([1, 2, 3], $values);
    }

    /**
     * Test mapWithKeys method
     */
    public function testMapWithKeys()
    {
        $array = [1, 2, 3];
        $mapped = Collection::collect($array)
            ->mapWithKeys(function ($item) {
                return ["key_{$item}" => $item * 2];
            })
            ->all();
        
        $this->assertEquals(['key_1' => 2, 'key_2' => 4, 'key_3' => 6], $mapped);
    }

    /**
     * Test all method returns array
     */
    public function testAll()
    {
        $array = [1, 2, 3];
        $result = Collection::collect($array)->all();
        
        $this->assertIsArray($result);
        $this->assertEquals($array, $result);
    }

    /**
     * Test count method
     */
    public function testCount()
    {
        $array = [1, 2, 3, 4, 5];
        $count = Collection::collect($array)->count();
        
        $this->assertEquals(5, $count);
    }

    /**
     * Test empty collection
     */
    public function testEmptyCollection()
    {
        $collection = Collection::collect([]);
        
        $this->assertEquals(0, $collection->count());
        $this->assertEquals([], $collection->all());
    }

    /**
     * Test chaining methods
     */
    public function testMethodChaining()
    {
        $array = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10];
        $result = Collection::collect($array)
            ->filter(function ($item) {
                return $item % 2 === 0;
            })
            ->map(function ($item) {
                return $item * 2;
            })
            ->values()
            ->all();
        
        $this->assertEquals([4, 8, 12, 16, 20], $result);
    }
}