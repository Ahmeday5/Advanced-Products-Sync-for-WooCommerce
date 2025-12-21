# Advanced Products Sync for WooCommerce

## Overview

A powerful and intelligent WooCommerce integration plugin designed for syncing products from an external ERP/API system (TheOneAPI). Specially optimized for fashion/retail stores with variable products (colors & sizes).

### Key Features
- **Full Variable Product Support**: Handles variations via `Product_ColorsSizes` array or grouped items with different colors.
- **Smart Stock Management**: 
  - Preserves existing stock on first sync.
  - Calculates stock difference on updates.
  - Prevents negative stock.
- **Hierarchical Categories**: Creates parent/child categories with images.
- **Duplicate-Free Images**: Smart detection to avoid re-uploading same images.
- **Flexible Sync**: Manual or scheduled full sync.
- **Secure Configuration**: All API credentials stored in WordPress options (no hardcoded keys).

## Requirements
- WordPress 5.8+
- WooCommerce 6.0+
- PHP 7.4+ with cURL & OpenSSL

## Installation
1. Upload plugin folder to `/wp-content/plugins/`
2. Activate the plugin
3. Go to **Tools → Advanced Products Sync** to configure:
   - API Username & Password
   - Encryption Key (32 chars) & IV (16 chars)
   - Main Categories URL
   - Default placeholder image
4. Run sync from the sync page

## Security
- Never commit real API keys
- All sensitive data configured via secure admin settings
- Uses WordPress transients for caching

## Usage
- Manual sync button for immediate updates
- Clear cache option
- Delete unused products/categories option

## Contributing
Issues and pull requests welcome!

## License
GPLv2 or later

## Author
Eng. Ahmed Ali – Custom retail integration solution
