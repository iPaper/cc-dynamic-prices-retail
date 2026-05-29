<?php
// Disable Error Reporting
error_reporting(1);
ini_set("display_errors", 1);

// Configuration settings
define("XML_FEED_PATH", "product_feed.xml");
define("MAX_WIDTH", 2000);
define("MAX_HEIGHT", 1000);
define("FALLBACK_WIDTH", 1000);
define("FALLBACK_HEIGHT", 1415);
define("CORNER_RADIUS", 1);
define("FONT_PATH", "fonts/1.ttf");
define("CACHE_DIRECTORY", "cache/");
define("CACHE_EXPIRATION_TIME", 7 * 24 * 60 * 60); // 7 days in seconds

// Error messages
define("ERROR_INVALID_ID", "Invalid product ID.");
define("ERROR_NO_ID", "No product ID provided in the string query");
define("ERROR_PRODUCT_NOT_FOUND", "Product not found.");
define("ERROR_INVALID_WIDTH", "Invalid width value.");
define("ERROR_INVALID_HEIGHT", "Invalid height value.");

// Load the product data from the feed
function loadProductData($id)
{
    $feedContent = file_get_contents(XML_FEED_PATH);
    $xml = simplexml_load_string(
        $feedContent,
        null,
        0,
        "http://www.w3.org/2005/Atom"
    );

    foreach ($xml->entry as $entry) {
        $entryId = (string) $entry->children("g", true)->id;
        if ($entryId === $id) {
            return $entry;
        }
    }

    return null;
}

// Validate and sanitize the ID parameter
function validateProductId($id)
{
    // Whitelist of allowed characters: alphanumeric, hyphen, and underscore
    $sanitizedId = preg_replace("/[^a-zA-Z0-9\-_]/", "", $id);

    if (empty($sanitizedId) || $sanitizedId !== $id) {
        throw new Exception(ERROR_INVALID_ID);
    }

    return $sanitizedId;
}

// Validate and sanitize the width parameter
function validateWidth($width)
{
    // Sanitize the width by ensuring it is a positive integer within the allowed range
    $sanitizedWidth = filter_var($width, FILTER_VALIDATE_INT, [
        "options" => [
            "min_range" => 1,
            "max_range" => MAX_WIDTH,
        ],
    ]);

    if ($sanitizedWidth === false) {
        throw new Exception(ERROR_INVALID_WIDTH);
    }

    return $sanitizedWidth;
}

// Validate and sanitize the height parameter
function validateHeight($height)
{
    // Sanitize the height by ensuring it is a positive integer within the allowed range
    $sanitizedHeight = filter_var($height, FILTER_VALIDATE_INT, [
        "options" => [
            "min_range" => 1,
            "max_range" => MAX_HEIGHT,
        ],
    ]);

    if ($sanitizedHeight === false) {
        throw new Exception(ERROR_INVALID_HEIGHT);
    }

    return $sanitizedHeight;
}

// Generate the product image
function generateProductImage($product, $width, $height)
{
    // Get the product ID and price
    $productId = (string) $product->children("g", true)->id;
    $price = (string) $product->children("g", true)->price;

    // Format the price to always have two decimal places
    $price = number_format((float)$price, 2, '.', '');

    // Create a unique cache key for the image including the price
    $cacheKey = md5($productId . "-" . $price);

    // Check if the image already exists in the cache directory
    $cachePath = CACHE_DIRECTORY . $cacheKey . ".png";
    if (
        file_exists($cachePath) &&
        filemtime($cachePath) > time() - CACHE_EXPIRATION_TIME
    ) {
        // Serve the cached image
        header("Content-Type: image/png");
        readfile($cachePath);
        exit();
    }

    // Create a new image with the specified dimensions and transparent background
    $image = imagecreatetruecolor($width, $height);
    imagesavealpha($image, true);
    $transparentColor = imagecolorallocatealpha($image, 0, 0, 0, 127);
    imagefill($image, 0, 0, $transparentColor);

    // Access the product price and split into main price and decimal
    $priceParts = explode('.', $price);
    $mainPrice = $priceParts[0];
    $decimalPrice = isset($priceParts[1]) ? $priceParts[1] : '';

    // Create a new color for the price label (white)
    $priceColorHex = "#242422"; // Hexadecimal color value for white
    $priceColorRgb = sscanf($priceColorHex, "#%2x%2x%2x");
    $priceColor = imagecolorallocate(
        $image,
        $priceColorRgb[0],
        $priceColorRgb[1],
        $priceColorRgb[2]
    );

    // Set the font path
    $fontPath = FONT_PATH;

    // Define a fixed scaling ratio for font size based on image dimensions
    $fontSizeRatio = 0.7; // 8% of the smaller dimension of the image
    $mainFontSize = $fontSizeRatio * min($width, $height); // Main font size based on image size
    $decimalFontSize = $mainFontSize * 0.6; // Decimal font size is 60% of the main font size

    // Calculate the bounding box for the main price and decimal price
    $priceBoundingBox = imagettfbbox($mainFontSize, 0, $fontPath, $mainPrice);
    $decimalBoundingBox = imagettfbbox($decimalFontSize, 0, $fontPath, $decimalPrice);

    // Calculate the total width needed for centering both parts together
    $totalWidth = ($priceBoundingBox[2] - $priceBoundingBox[0]);
    if ($decimalPrice !== '' && $decimalPrice !== '00') {
        $totalWidth += ($decimalBoundingBox[2] - $decimalBoundingBox[0]) + 5; // 5 is spacing between main and decimal
    }

    // Calculate the x and y coordinates for centering the main price
    $priceX = ($width - $totalWidth) / 2;
    $priceY = ($height + ($priceBoundingBox[1] - $priceBoundingBox[7])) / 2;

    // Add the main price label to the image
    imagettftext(
        $image,
        $mainFontSize,
        0,
        $priceX,
        $priceY,
        $priceColor,
        $fontPath,
        $mainPrice
    );

    // If the decimal part is not '00' or empty, draw it
    if ($decimalPrice !== '' && $decimalPrice !== '00') {
        // Position the decimal price slightly raised and to the right of the main price
        $decimalX = $priceX + ($priceBoundingBox[2] - $priceBoundingBox[0]) + 5; // Adjust '5' as needed for spacing
        $decimalY = $priceY - ($mainFontSize * 0.6); // Adjust '- 0.2' as needed to raise the decimal

        // Add the decimal price to the image
        imagettftext(
            $image,
            $decimalFontSize,
            0,
            $decimalX,
            $decimalY,
            $priceColor,
            $fontPath,
            $decimalPrice
        );
    }

    // Save the image to the cache directory
    imagepng($image, $cachePath);

    // Set the output format to PNG
    header("Content-Type: image/png");

    // Output the image content to the browser
    imagepng($image);

    // Destroy the image
    imagedestroy($image);
}

// Main code execution
$id = isset($_GET["id"]) ? trim($_GET["id"]) : null;
if (empty($id)) {
    echo ERROR_NO_ID;
    exit();
}

try {
    $productId = validateProductId($id);

    $product = loadProductData($productId);
    if (!$product) {
        echo ERROR_PRODUCT_NOT_FOUND;
        exit();
    }

    $width = isset($_GET["w"]) ? intval($_GET["w"]) : FALLBACK_WIDTH;
    $width = validateWidth($width);

    $height = isset($_GET["h"]) ? intval($_GET["h"]) : FALLBACK_HEIGHT;
    $height = validateHeight($height);

    generateProductImage($product, $width, $height);
} catch (Exception $e) {
    echo $e->getMessage();
    exit();
}
?>
