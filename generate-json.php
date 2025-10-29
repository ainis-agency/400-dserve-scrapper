<?php

declare(strict_types=1);

class MenuExtractor
{
    private const CURRENCY_SYMBOL = '€';
    private const DATE_FORMAT = 'Y-m-d H:i:s';
    private const TIMESTAMP_FORMAT = 'Y-m-d_H-i-s';
    
    private DOMXPath $xpath;
    
    private array $selectors = [
        'restaurant_title' => '//h1[contains(@class, "fyfMnT")]',
        'title_fallback' => '//title',
        'categories' => '//button[contains(@class, "sc-dnwKUv")]//p',
        'menu_items' => '//div[contains(@class, "sc-fYdXmn eELZOp")]',
        'item_name' => './/h1[contains(@class, "cHyuYL")]',
        'item_description' => './/p[contains(@class, "jWPKzu")]',
        'item_price' => './/span[contains(text(), "€")]',
        'item_image' => './/img'
    ];
    
    public function extractMenu(string $htmlContent): array
    {
        $this->initializeDom($htmlContent);
        
        return [
            'restaurant_name' => $this->getRestaurantName(),
            'categories' => $this->getCategories(),
            'menu_items' => $this->getMenuItems(),
            'total_items' => count($this->getMenuItems()),
            'scraped_at' => date(self::DATE_FORMAT)
        ];
    }
    
    private function initializeDom(string $htmlContent): void
    {
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML($htmlContent, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        
        $this->xpath = new DOMXPath($dom);
    }
    
    private function getRestaurantName(): string
    {
        $node = $this->xpath->query($this->selectors['restaurant_title'])->item(0);
        if ($node) {
            return trim($node->textContent);
        }
        
        $node = $this->xpath->query($this->selectors['title_fallback'])->item(0);
        return $node ? trim($node->textContent) : 'Unknown Restaurant';
    }
    
    private function getCategories(): array
    {
        $categories = [];
        $nodes = $this->xpath->query($this->selectors['categories']);
        
        foreach ($nodes as $node) {
            $category = trim($node->textContent);
            if ($category) {
                $categories[] = $category;
            }
        }
        
        return array_unique($categories);
    }
    
    private function getMenuItems(): array
    {
        $items = [];
        $nodes = $this->xpath->query($this->selectors['menu_items']);
        
        foreach ($nodes as $node) {
            $item = $this->parseMenuItem($node);
            if ($item) {
                $items[] = $item;
            }
        }
        
        return $items;
    }
    
    private function parseMenuItem(DOMNode $itemNode): ?array
    {
        $name = $this->extractNodeText($this->selectors['item_name'], $itemNode);
        
        if (!$name) {
            return null;
        }
        
        return [
            'name' => $name,
            'description' => $this->extractNodeText($this->selectors['item_description'], $itemNode),
            'price' => $this->extractPrice($itemNode)['formatted'],
            'price_numeric' => $this->extractPrice($itemNode)['numeric'],
            'image_url' => $this->extractImageUrl($itemNode),
            'currency' => self::CURRENCY_SYMBOL
        ];
    }
    
    private function extractNodeText(string $selector, DOMNode $contextNode): string
    {
        $node = $this->xpath->query($selector, $contextNode)->item(0);
        return $node ? trim($node->textContent) : '';
    }
    
    private function extractPrice(DOMNode $itemNode): array
    {
        $priceNode = $this->xpath->query($this->selectors['item_price'], $itemNode)->item(0);
        
        if (!$priceNode) {
            return ['formatted' => '', 'numeric' => 0];
        }
        
        $priceText = trim($priceNode->textContent);
        preg_match('/(\d+[.,]\d+)/', $priceText, $matches);
        
        $numericPrice = !empty($matches[1]) 
            ? (float) str_replace(',', '.', $matches[1]) 
            : 0;
        
        return [
            'formatted' => $priceText,
            'numeric' => $numericPrice
        ];
    }
    
    private function extractImageUrl(DOMNode $itemNode): string
    {
        $imageNode = $this->xpath->query($this->selectors['item_image'], $itemNode)->item(0);
        return $imageNode ? $imageNode->getAttribute('src') : '';
    }
    
    public function exportToJson(array $menuData, string $filename = 'menu.json'): string
    {
        file_put_contents(
            $filename, 
            json_encode($menuData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );
        return $filename;
    }
    
    public function exportToCsv(array $menuData, string $filename = 'menu.csv'): string
    {
        $file = fopen($filename, 'w');
        
        fputcsv($file, ['Name', 'Description', 'Price', 'Price Numeric', 'Image URL']);
        
        foreach ($menuData['menu_items'] as $item) {
            fputcsv($file, [
                $item['name'],
                $item['description'],
                $item['price'],
                $item['price_numeric'],
                $item['image_url']
            ]);
        }
        
        fclose($file);
        return $filename;
    }
    
    public function displaySummary(array $menuData): void
    {
        echo sprintf("Restaurant: %s\n", $menuData['restaurant_name']);
        echo sprintf("Total Items: %d\n", $menuData['total_items']);
        echo sprintf("Categories: %s\n", implode(', ', $menuData['categories']));
        echo sprintf("Scraped at: %s\n\n", $menuData['scraped_at']);
    }
}

class CliHandler
{
    private MenuExtractor $extractor;
    
    public function __construct()
    {
        $this->extractor = new MenuExtractor();
    }
    
    public function execute(array $argv): int
    {
        if (count($argv) < 2) {
            $this->showUsage();
            return 1;
        }
        
        $htmlFile = $argv[1];
        
        if (!$this->validateFile($htmlFile)) {
            return 1;
        }
        
        return $this->processFile($htmlFile);
    }
    
    private function showUsage(): void
    {
        echo "Usage: php generate-json.php <html_file>\n";
    }
    
    private function validateFile(string $filepath): bool
    {
        if (!file_exists($filepath)) {
            echo "Error: HTML file '$filepath' not found.\n";
            return false;
        }
        return true;
    }
    
    private function processFile(string $htmlFile): int
    {
        echo "Processing HTML file: $htmlFile\n";
        
        $htmlContent = file_get_contents($htmlFile);
        
        if ($htmlContent === false) {
            echo "Error: Could not read HTML file.\n";
            return 1;
        }
        
        $menuData = $this->extractor->extractMenu($htmlContent);
        $this->extractor->displaySummary($menuData);
        
        $timestamp = date('Y-m-d_H-i-s');
        
        $jsonFile = "menu_{$timestamp}.json";
        $this->extractor->exportToJson($menuData, $jsonFile);
        echo "Menu exported to JSON: $jsonFile\n";
        
        $csvFile = "menu_{$timestamp}.csv";
        $this->extractor->exportToCsv($menuData, $csvFile);
        echo "Menu exported to CSV: $csvFile\n";
        
        echo "\nProcessing completed successfully.\n";
        
        return 0;
    }
}

if (php_sapi_name() === 'cli') {
    $handler = new CliHandler();
    exit($handler->execute($argv));
} else {
    http_response_code(400);
    echo "This script is designed to run from command line.\n";
}