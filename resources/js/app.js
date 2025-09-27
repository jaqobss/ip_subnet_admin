import './bootstrap';
import Alpine from 'alpinejs';

// Make Alpine available globally
window.Alpine = Alpine;

// Alpine.js components
Alpine.data('dashboard', () => ({
    stats: {},
    loading: false,
    
    async refreshStats() {
        this.loading = true;
        try {
            const response = await fetch('/dashboard/stats');
            this.stats = await response.json();
        } catch (error) {
            console.error('Error fetching stats:', error);
        } finally {
            this.loading = false;
        }
    },
    
    init() {
        this.refreshStats();
        // Refresh stats every 30 seconds
        setInterval(() => this.refreshStats(), 30000);
    }
}));

Alpine.data('ipSearch', () => ({
    query: '',
    results: [],
    loading: false,
    
    async search() {
        if (this.query.length < 3) {
            this.results = [];
            return;
        }
        
        this.loading = true;
        try {
            const response = await fetch(`/api/ip-addresses/search?q=${encodeURIComponent(this.query)}`);
            this.results = await response.json();
        } catch (error) {
            console.error('Error searching IPs:', error);
            this.results = [];
        } finally {
            this.loading = false;
        }
    },
    
    selectIp(ip) {
        window.location.href = `/ip-addresses/${ip.id}`;
    }
}));

Alpine.data('bulkActions', () => ({
    selectedItems: [],
    selectAll: false,
    
    toggleAll() {
        if (this.selectAll) {
            this.selectedItems = Array.from(document.querySelectorAll('input[name="bulk_ids[]"]')).map(input => input.value);
        } else {
            this.selectedItems = [];
        }
    },
    
    updateSelectAll() {
        const allCheckboxes = document.querySelectorAll('input[name="bulk_ids[]"]');
        this.selectAll = this.selectedItems.length === allCheckboxes.length;
    },
    
    async bulkUpdateMonitoring(isMonitored) {
        if (this.selectedItems.length === 0) {
            alert('Please select at least one IP address');
            return;
        }
        
        try {
            const response = await fetch('/ip-addresses/bulk-monitoring', {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({
                    ip_ids: this.selectedItems,
                    is_monitored: isMonitored
                })
            });
            
            const result = await response.json();
            if (result.success) {
                location.reload();
            } else {
                alert('Error updating monitoring status');
            }
        } catch (error) {
            console.error('Error updating monitoring status:', error);
            alert('Error updating monitoring status');
        }
    }
}));

Alpine.data('chartData', (type) => ({
    data: [],
    loading: false,
    
    async loadData() {
        this.loading = true;
        try {
            const response = await fetch(`/dashboard/chart-data?type=${type}`);
            this.data = await response.json();
        } catch (error) {
            console.error('Error loading chart data:', error);
        } finally {
            this.loading = false;
        }
    },
    
    init() {
        this.loadData();
    }
}));

// Start Alpine
Alpine.start();
