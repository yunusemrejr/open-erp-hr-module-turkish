#!/bin/bash
# YUNUS ERP HR Database Backup Cron Installation Script
# This script sets up the automated database backup system

set -e  # Exit on any error

echo "=========================================="
echo "YUNUS ERP HR Database Backup Setup"
echo "=========================================="

# Get the absolute path to the ERP HR directory
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(dirname "$SCRIPT_DIR")"
BACKUP_SCRIPT="$PROJECT_DIR/cron/database_backup.php"

echo "Project directory: $PROJECT_DIR"
echo "Backup script: $BACKUP_SCRIPT"
echo ""

# Check if PHP is available
if ! command -v php &> /dev/null; then
    echo "❌ PHP is not installed or not in PATH"
    exit 1
fi
echo "✅ PHP found: $(which php)"

# Check if mysqldump is available
if ! command -v mysqldump &> /dev/null; then
    echo "❌ mysqldump is not installed or not in PATH"
    echo "Install MySQL client tools: sudo apt-get install mysql-client"
    exit 1
fi
echo "✅ mysqldump found: $(which mysqldump)"

# Check if zip is available
if ! command -v zip &> /dev/null; then
    echo "❌ zip is not installed or not in PATH"
    echo "Install zip utility: sudo apt-get install zip"
    exit 1
fi
echo "✅ zip found: $(which zip)"

# Make script executable
echo ""
echo "🔧 Setting up script permissions..."
chmod +x "$BACKUP_SCRIPT"
echo "✅ Script permissions set"

# Test script syntax
echo ""
echo "🔍 Testing script syntax..."
if php -l "$BACKUP_SCRIPT" &> /dev/null; then
    echo "✅ Script syntax is valid"
else
    echo "❌ Script syntax errors found"
    exit 1
fi

# Check write permissions to root directory
echo ""
echo "🔍 Checking backup directory permissions..."
if [ -w "/" ]; then
    echo "✅ Write permissions to root directory confirmed"
else
    echo "⚠️  No write permissions to root directory"
    echo "   The backup script will attempt to write to /"
    echo "   You may need to adjust permissions or modify the script"
fi

# Backup current crontab
echo ""
echo "💾 Backing up current crontab..."
crontab -l > /tmp/crontab_backup_$(date +%Y%m%d_%H%M%S) 2>/dev/null || true
echo "✅ Crontab backed up"

# Add cron job
echo ""
echo "📅 Setting up cron job for Friday midnight backups..."
CRON_JOB="0 0 * * 5 $(which php) $BACKUP_SCRIPT"

# Check if cron job already exists
if crontab -l 2>/dev/null | grep -q "$BACKUP_SCRIPT"; then
    echo "⚠️  Backup cron job already exists"
    echo "Current cron jobs:"
    crontab -l | grep -v '^#' | grep -v '^$'
else
    # Add the cron job
    (crontab -l 2>/dev/null; echo "# YUNUS ERP HR Database Backup - Every Friday at midnight"; echo "$CRON_JOB") | crontab -
    echo "✅ Cron job added successfully"
fi

# Display current cron jobs
echo ""
echo "📋 Current cron jobs:"
crontab -l | grep -v '^#' | grep -v '^$'

echo ""
echo "=========================================="
echo "🎉 Installation completed successfully!"
echo "=========================================="
echo ""
echo "📖 Next steps:"
echo "1. Monitor the first backup run in system logs:"
echo "   grep 'YUNUS ERP HR Database Backup' /var/log/syslog"
echo ""
echo "2. Check backup files in backup directory:"
echo "   ls -la /home/pi9ns0tmjtto/private/erp_database_backup_*.zip"
echo ""
echo "3. Test the backup manually:"
echo "   $BACKUP_SCRIPT"
echo ""
echo "📚 For more information, see:"
echo "   $SCRIPT_DIR/DATABASE_BACKUP_README.md"
echo ""
echo "=========================================="
