<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/config/doctrine.php';

use App\Models\Transaction;
use App\Models\Category;
use App\Models\Tag;

echo "Clearing existing data..." . PHP_EOL;

$em = createEntityManager();
$conn = $em->getConnection();

$conn->executeStatement("TRUNCATE TABLE transaction_tags, transactions, tags, categories RESTART IDENTITY CASCADE");

echo "Loading seed data from centralized JSON files..." . PHP_EOL;

$seedDataPath = __DIR__ . '/../data';
$categoriesData = json_decode(file_get_contents($seedDataPath . '/categories.json'), true);
$transactionsData = json_decode(file_get_contents($seedDataPath . '/transactions.json'), true);

echo "Seeding database with initial data..." . PHP_EOL;

$categories = [];

foreach ($categoriesData as $catName) {
    $category = new Category();
    $category->setName($catName);
    $em->persist($category);
    $categories[$catName] = $category;
}

$em->flush();

// Create tags
echo "Creating tags..." . PHP_EOL;
$tagNames = ['work', 'travel', 'reimbursable', 'personal', 'business', 'recurring', 'one-time'];
$tags = [];

foreach ($tagNames as $tagName) {
    $tag = new Tag();
    $tag->setName($tagName);
    $em->persist($tag);
    $tags[$tagName] = $tag;
}

$em->flush();

// Helper function to assign tags based on transaction data
$assignTags = function($transaction, $data) use ($tags) {
    $description = strtolower($data['description']);
    $category = strtolower($data['category']);
    
    // Assign tags based on description and category
    if (strpos($description, 'salary') !== false || 
        strpos($description, 'freelance') !== false || 
        strpos($description, 'bonus') !== false ||
        strpos($description, 'dividend') !== false ||
        $category === 'income' || 
        $category === 'work') {
        $transaction->addTag($tags['work']);
    }
    
    if (strpos($description, 'travel') !== false || 
        strpos($description, 'transportation') !== false ||
        strpos($description, 'gas') !== false ||
        $category === 'travel' || 
        $category === 'transport') {
        $transaction->addTag($tags['travel']);
    }
    
    if (strpos($description, 'rent') !== false || 
        strpos($description, 'subscription') !== false ||
        strpos($description, 'membership') !== false ||
        strpos($description, 'bill') !== false) {
        $transaction->addTag($tags['recurring']);
    } else {
        $transaction->addTag($tags['one-time']);
    }
    
    if ($category === 'work' || 
        strpos($description, 'software') !== false ||
        strpos($description, 'license') !== false) {
        $transaction->addTag($tags['business']);
    } else {
        $transaction->addTag($tags['personal']);
    }
    
    // Mark some transactions as reimbursable
    if (strpos($description, 'travel') !== false || 
        strpos($description, 'transportation') !== false ||
        strpos($description, 'gas') !== false ||
        ($category === 'work' && $data['type'] === 'debit')) {
        $transaction->addTag($tags['reimbursable']);
    }
};

foreach ($transactionsData as $data) {
    $transaction = new Transaction();
    $transaction->setDescription($data['description']);
    $transaction->setAmount($data['amount']);
    $transaction->setType($data['type']);
    $transaction->setCategory($categories[$data['category']]);
    $transaction->setUserId($data['user_id']);
    $transaction->setDate(new DateTime($data['date']));
    
    // Assign tags to transaction
    $assignTags($transaction, $data);
    
    $em->persist($transaction);
}

$em->flush();

echo "Database seeded successfully." . PHP_EOL;
echo "Seeded " . count($categoriesData) . " categories, " . count($tagNames) . " tags, and " . count($transactionsData) . " transactions" . PHP_EOL;
