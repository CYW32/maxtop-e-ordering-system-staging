<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\Item;
use App\Models\Uom;
use App\Models\Category;

class StagingItemSeeder extends Seeder
{
    public function run(): void
    {
        // 确保文件名与您上传到 storage/app/ 的文件完全一致
        $csvFile = storage_path('app/maxtop_latest_item.csv');

        if (!file_exists($csvFile)) {
            $this->command->error('File not found: ' . $csvFile);
            return;
        }

        $file = fopen($csvFile, 'r');
        $headers = fgetcsv($file);

        if (!in_array('sku', $headers)) {
            $this->command->error("Column 'sku' not found! Headers detected: " . implode(', ', $headers));
            fclose($file);
            return;
        }

        $successCount = 0;
        $categoryLinkCount = 0;

        while (($data = fgetcsv($file, 1000, ',')) !== false) {
            if (count($headers) !== count($data)) {
                continue;
            }

            $row = array_combine($headers, $data);

            // 1. Create or Update the Item
            $item = Item::updateOrCreate(
                ['sku' => trim($row['sku'])],
                [
                    'name' => trim($row['name'] ?? ''),
                    'description' => $row['description'] ?? null,
                    'status' => 'active',
                ],
            );
            $successCount++;

            // 2. Pricing
            if (!empty($row['uom_name'])) {
                Uom::updateOrCreate(['item_id' => $item->id, 'uom_name' => trim($row['uom_name'])], ['rate_qty' => intval($row['rate_qty'] ?? 1), 'price' => floatval($row['price'] ?? 0), 'status' => 'active']);
            }
            if (!empty($row['uom_name_2'])) {
                Uom::updateOrCreate(['item_id' => $item->id, 'uom_name' => trim($row['uom_name_2'])], ['rate_qty' => intval($row['rate_qty_2'] ?? 1), 'price' => floatval($row['price_2'] ?? 0), 'status' => 'active']);
            }

            // 3. Category 链接 (智能识别多重列名)
            // 无论你的表头写的是 category_name, category, Category 还是 Group，都能识别到！
            $categoryName = $row['category_name'] ?? ($row['category'] ?? ($row['Category'] ?? ($row['Group'] ?? null)));

            if (!empty($categoryName)) {
                $categoryName = trim($categoryName);

                // 检索或创建分类
                $category = Category::firstOrCreate(['name' => $categoryName], ['status' => 'active']);

                // 核心：把 Item 和 Category 链接（绑定）起来
                DB::table('category_item')->updateOrInsert([
                    'category_id' => $category->id,
                    'item_id' => $item->id,
                ]);

                $categoryLinkCount++;
            }
        }

        fclose($file);

        // 在终端打印最终的成功结果
        $this->command->info('✅ Import Summary:');
        $this->command->info("- Items Imported/Updated: {$successCount}");
        $this->command->info("- Categories Successfully Linked: {$categoryLinkCount}");

        if ($categoryLinkCount === 0) {
            $this->command->warn('⚠️ 注意：没有任何商品链接到分类。请检查 CSV 文件中是否有包含分类的列 (例如: category_name)！');
        }
    }
}
