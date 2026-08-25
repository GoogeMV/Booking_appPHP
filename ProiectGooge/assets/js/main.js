// Main JavaScript functionality
document.addEventListener('DOMContentLoaded', function() {
    // Initialize tooltips
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });

    // Initialize popovers
    var popoverTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="popover"]'));
    var popoverList = popoverTriggerList.map(function (popoverTriggerEl) {
        return new bootstrap.Popover(popoverTriggerEl);
    });

    // Search form validation
    const searchForm = document.querySelector('form[action="properties.php"]');
    if (searchForm) {
        searchForm.addEventListener('submit', function(e) {
            const checkin = document.getElementById('checkin');
            const checkout = document.getElementById('checkout');
            
            if (checkin.value && checkout.value) {
                const checkinDate = new Date(checkin.value);
                const checkoutDate = new Date(checkout.value);
                
                if (checkinDate >= checkoutDate) {
                    e.preventDefault();
                    alert('Data de check-out trebuie să fie după data de check-in!');
                    return false;
                }
                
                if (checkinDate < new Date()) {
                    e.preventDefault();
                    alert('Data de check-in nu poate fi în trecut!');
                    return false;
                }
            }
        });
    }

    // Price range slider
    const priceRange = document.getElementById('price-range');
    if (priceRange) {
        priceRange.addEventListener('input', function() {
            const priceDisplay = document.getElementById('price-display');
            if (priceDisplay) {
                priceDisplay.textContent = this.value + ' RON';
            }
        });
    }

    // Property filter functionality
    const filterForm = document.getElementById('filter-form');
    if (filterForm) {
        filterForm.addEventListener('change', function() {
            this.submit();
        });
    }

    // Image gallery
    const propertyImages = document.querySelectorAll('.property-gallery img');
    propertyImages.forEach(img => {
        img.addEventListener('click', function() {
            const modal = document.getElementById('imageModal');
            const modalImg = modal.querySelector('.modal-body img');
            modalImg.src = this.src;
            new bootstrap.Modal(modal).show();
        });
    });

    // Booking form validation
    const bookingForm = document.getElementById('booking-form');
    if (bookingForm) {
        bookingForm.addEventListener('submit', function(e) {
            const checkin = this.querySelector('input[name="checkin"]');
            const checkout = this.querySelector('input[name="checkout"]');
            const guests = this.querySelector('select[name="guests"]');
            
            if (!checkin.value || !checkout.value) {
                e.preventDefault();
                alert('Vă rugăm să selectați datele de check-in și check-out!');
                return false;
            }
            
            if (!guests.value) {
                e.preventDefault();
                alert('Vă rugăm să selectați numărul de oaspeți!');
                return false;
            }
            
            const checkinDate = new Date(checkin.value);
            const checkoutDate = new Date(checkout.value);
            
            if (checkinDate >= checkoutDate) {
                e.preventDefault();
                alert('Data de check-out trebuie să fie după data de check-in!');
                return false;
            }
        });
    }

    // Auto-hide alerts
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        if (alert.classList.contains('alert-success')) {
            setTimeout(() => {
                alert.classList.add('fade');
                setTimeout(() => alert.remove(), 150);
            }, 3000);
        }
    });

    // Confirm delete actions
    const deleteButtons = document.querySelectorAll('.btn-delete');
    deleteButtons.forEach(btn => {
        btn.addEventListener('click', function(e) {
            if (!confirm('Sunteți sigur că doriți să ștergeți acest element?')) {
                e.preventDefault();
                return false;
            }
        });
    });

    // Dynamic table sorting
    const sortableHeaders = document.querySelectorAll('.sortable');
    sortableHeaders.forEach(header => {
        header.addEventListener('click', function() {
            const table = this.closest('table');
            const tbody = table.querySelector('tbody');
            const rows = Array.from(tbody.querySelectorAll('tr'));
            const index = Array.from(this.parentNode.children).indexOf(this);
            const isAsc = this.classList.contains('asc');
            
            // Remove sorting classes from all headers
            sortableHeaders.forEach(h => h.classList.remove('asc', 'desc'));
            
            // Add appropriate class to current header
            this.classList.add(isAsc ? 'desc' : 'asc');
            
            // Sort rows
            rows.sort((a, b) => {
                const aVal = a.children[index].textContent.trim();
                const bVal = b.children[index].textContent.trim();
                
                // Check if values are numbers
                if (!isNaN(aVal) && !isNaN(bVal)) {
                    return isAsc ? bVal - aVal : aVal - bVal;
                }
                
                // String comparison
                return isAsc ? bVal.localeCompare(aVal) : aVal.localeCompare(bVal);
            });
            
            // Reappend sorted rows
            rows.forEach(row => tbody.appendChild(row));
        });
    });

    // Chart initialization (if Chart.js is loaded)
    if (typeof Chart !== 'undefined') {
        // Booking statistics chart
        const bookingStatsCtx = document.getElementById('bookingStatsChart');
        if (bookingStatsCtx) {
            initBookingStatsChart(bookingStatsCtx);
        }
        
        // Revenue chart
        const revenueCtx = document.getElementById('revenueChart');
        if (revenueCtx) {
            initRevenueChart(revenueCtx);
        }
    }
});

// Chart initialization functions
function initBookingStatsChart(ctx) {
    fetch('api/booking_stats.php')
        .then(response => response.json())
        .then(data => {
            new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: data.labels,
                    datasets: [{
                        data: data.values,
                        backgroundColor: [
                            '#667eea',
                            '#764ba2',
                            '#f093fb',
                            '#f5576c',
                            '#4facfe'
                        ]
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });
        });
}

function initRevenueChart(ctx) {
    fetch('api/revenue_stats.php')
        .then(response => response.json())
        .then(data => {
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: data.labels,
                    datasets: [{
                        label: 'Venituri (RON)',
                        data: data.values,
                        borderColor: '#667eea',
                        backgroundColor: 'rgba(102, 126, 234, 0.1)',
                        fill: true,
                        tension: 0.4
                    }]
                },
                options: {
                    responsive: true,
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return value + ' RON';
                                }
                            }
                        }
                    }
                }
            });
        });
}

// Utility functions
function showLoading(element) {
    element.innerHTML = '<span class="loading"></span> Se încarcă...';
    element.disabled = true;
}

function hideLoading(element, originalText) {
    element.innerHTML = originalText;
    element.disabled = false;
}

function formatPrice(price) {
    return new Intl.NumberFormat('ro-RO', {
        style: 'currency',
        currency: 'RON'
    }).format(price);
}

function formatDate(dateString) {
    const date = new Date(dateString);
    return date.toLocaleDateString('ro-RO', {
        year: 'numeric',
        month: 'long',
        day: 'numeric'
    });
}

// AJAX helper function
function makeRequest(url, method = 'GET', data = null) {
    const options = {
        method: method,
        headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        }
    };
    
    if (data && method !== 'GET') {
        options.body = JSON.stringify(data);
    }
    
    return fetch(url, options)
        .then(response => {
            if (!response.ok) {
                throw new Error('Network response was not ok');
            }
            return response.json();
        });
}
