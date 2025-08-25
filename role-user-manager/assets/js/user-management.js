jQuery(document).ready(function($) {
    'use strict';
    
    // Debug logging helpers (enable by setting window.rumDebug = true or localStorage.setItem('rumDebug','1'))
    const RUM_DEBUG = (typeof window !== 'undefined' && (window.rumDebug === true || localStorage.getItem('rumDebug') === '1'));
    function rumLog() {
        if (!RUM_DEBUG) return;
        try { console.log.apply(console, ['[RUM]'].concat(Array.prototype.slice.call(arguments))); } catch (e) {}
    }
    function rumGroup(label) {
        if (!RUM_DEBUG) return;
        if (console && console.groupCollapsed) { console.groupCollapsed('[RUM]', label); }
    }
    function rumGroupEnd() {
        if (!RUM_DEBUG) return;
        if (console && console.groupEnd) { console.groupEnd(); }
    }

    // Initialize user management functionality
    initUserManagement();
    initModalEditing();
    
    function initUserManagement() {
        rumLog('initUserManagement: binding events');
        // Handle filter form submission
        $('#rum-user-filters').on('submit', function(e) {
            e.preventDefault();
            rumLog('Filter form submitted');
            applyFilters();
        });
        
        // Handle clear filters button
        $('#clear-filters').on('click', function() {
            rumLog('Clear filters clicked');
            clearFilters();
        });
        
        // Handle export users button
        $('#export-users').on('click', function() {
            rumLog('Export users clicked');
            exportUsers();
        });
        
        // Handle filter changes for real-time updates (optional)
        $('#filter_role, #filter_program, #filter_site').on('change', function() {
            rumLog('Filter changed', this.id, $(this).val());
            // Uncomment the line below if you want real-time filtering
            // applyFilters();
        });
        rumLog('initUserManagement: ready');
    }
    
    /**
     * Initialize modal editing functionality
     */
    function initModalEditing() {
        rumLog('initModalEditing: binding modal events');
        // Handle edit user button clicks
        $(document).on('click', '.rum-edit-user-btn', function() {
            const userId = $(this).data('user-id');
            const userName = $(this).data('user-name');
            rumLog('Edit button clicked', { userId, userName });
            
            // Load user data and show modal
            loadUserData(userId, userName);
        });
        
        // Handle modal close button
        $(document).on('click', '.rum-modal-close, #rum-cancel-user-changes', function() {
            rumLog('Modal close/cancel clicked');
            closeModal();
        });
        
        // Handle modal backdrop click
        $(document).on('click', '#rum-edit-user-modal', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });
        
        // Handle save changes button
        $(document).on('click', '#rum-save-user-changes', function() {
            rumGroup('click#save');
            saveUserChanges();
            rumGroupEnd();
        });
        
        // Handle role change to show/hide fields based on role
        $(document).on('change', '#rum-edit-role', function() {
            rumLog('Role dropdown changed', $(this).val());
            handleRoleChange();
        });
        
        // Handle parent user change for Site Supervisor and Frontline Staff
        $(document).on('change', '#rum-edit-parent', function() {
            rumLog('Parent dropdown changed', $(this).val());
            handleParentChange();
        });
        
        // Handle program change for Program Leader
        $(document).on('change', '#rum-edit-program', function() {
            rumLog('Program dropdown changed', $(this).val());
            handleProgramChange();
        });
        
        // Handle escape key to close modal
        $(document).on('keydown', function(e) {
            if (e.key === 'Escape' && $('#rum-edit-user-modal').is(':visible')) {
                rumLog('Escape pressed: closing modal');
                closeModal();
            }
        });
    }
    
    /**
     * Handle role change to show/hide appropriate fields
     */
    function handleRoleChange() {
        const selectedRole = $('#rum-edit-role').val();
        
        rumGroup('handleRoleChange');
        rumLog('Selected role:', selectedRole);
        
        // Hide all groups first
        $('#rum-parent-user-group, #rum-program-group, #rum-sites-group').hide();
        rumLog('Hid parent/program/sites groups');
        
        // Clear all values
        $('#rum-edit-parent, #rum-edit-program, #rum-edit-sites').val('');
        rumLog('Cleared parent/program/sites values');
        
        if (!selectedRole) {
            rumGroupEnd();
            return;
        }
        
        switch (selectedRole) {
            case 'data-viewer':
                // Data Viewer: No parent, no program, no sites
                $('#rum-parent-help-text').text('Data Viewers do not have a parent user.');
                $('#rum-program-help-text').text('Data Viewers are not assigned to any program.');
                $('#rum-sites-help-text').text('Data Viewers are not assigned to any sites.');
                rumLog('Configured UI for data-viewer');
                break;
                
            case 'program-leader':
                // Program Leader: No parent, must select program, multiple sites
                $('#rum-program-group').show();
                $('#rum-sites-group').show();
                $('#rum-program-help-text').text('Program Leaders must be assigned to one program.');
                $('#rum-sites-help-text').text('Program Leaders can be assigned to multiple sites within their program.');
                rumLog('Configured UI for program-leader; loading sites for program');
                rumLog('loading sites for program');
                loadSitesForProgram();
                break;
                
            case 'site-supervisor':
                // Site Supervisor: Must select parent (Program Leader), inherit program, select one site
                $('#rum-parent-user-group').show();
                $('#rum-sites-group').show();
                $('#rum-parent-help-text').text('Site Supervisors must select a parent user who is a Program Leader.');
                $('#rum-sites-help-text').text('Site Supervisors are assigned to one site within their parent\'s program.');
                rumLog('Configured UI for site-supervisor; loading parent users');
                loadParentUsers('program-leader');
                break;
                
            case 'frontline-staff':
                // Frontline Staff: Must select parent (Site Supervisor), inherit program and site
                $('#rum-parent-user-group').show();
                $('#rum-parent-help-text').text('Frontline Staff must select a parent user who is a Site Supervisor.');
                $('#rum-sites-help-text').text('Frontline Staff automatically inherit their parent\'s program and site.');
                rumLog('Configured UI for frontline-staff; loading parent users');
                loadParentUsers('site-supervisor');
                break;
        }
        rumGroupEnd();
    }
    
    /**
     * Handle parent user change
     */
    function handleParentChange() {
        const selectedRole = $('#rum-edit-role').val();
        const selectedParent = $('#rum-edit-parent').val();
        rumLog('handleParentChange', { selectedRole, selectedParent });
        
        if (!selectedParent) {
            $('#rum-edit-program').val('');
            $('#rum-edit-sites').val('');
            rumLog('Parent cleared; reset program and sites');
            return;
        }
        
        if (selectedRole === 'site-supervisor') {
            // For Site Supervisor: inherit program from parent, load sites for that program
            rumLog('Loading parent program for Site Supervisor');
            loadParentProgram(selectedParent);
        } else if (selectedRole === 'frontline-staff') {
            // For Frontline Staff: inherit both program and site from parent
            rumLog('Loading parent program and site for Frontline Staff');
            loadParentProgramAndSite(selectedParent);
        }
    }
    
    /**
     * Handle program change for Program Leader
     */
    function handleProgramChange() {
        const selectedProgram = $('#rum-edit-program').val();
        rumLog('handleProgramChange', selectedProgram);
        
        if (selectedProgram) {
            loadSitesForProgram(selectedProgram);
        } else {
            $('#rum-edit-sites').empty().append('<option value="">-- Select Sites --</option>');
            rumLog('Cleared sites because no program selected');
        }
    }
    
    /**
     * Load parent users for a specific role
     */
    function loadParentUsers(parentRole) {
        rumGroup('loadParentUsers');
        rumLog('Requesting users for role:', parentRole);
        
        return $.ajax({
            url: rum_user_management.ajax_url,
            type: 'POST',
            data: {
                action: 'rum_get_users_by_role',
                role: parentRole,
                nonce: rum_user_management.nonce
            },
            success: function(response) {
                rumLog('Parent users response:', response);
                if (response.success) {
                    const $select = $('#rum-edit-parent');
                    $select.empty().append('<option value="">-- Select Parent User --</option>');
                    
                    if (response.data.users && response.data.users.length > 0) {
                        response.data.users.forEach(user => {
                            $select.append(`<option value="${user.ID}">${user.display_name}</option>`);
                        });
                        rumLog('Populated parent select with', response.data.users.length, 'users');
                    } else {
                        rumLog('No users found for role:', parentRole);
                    }
                } else {
                    rumLog('Failed to load parent users:', response.data);
                }
            },
            error: function(xhr, status, error) {
                rumLog('Failed to load parent users:', error);
                rumLog('Response:', xhr.responseText);
            }
        });
        rumGroupEnd();
    }
    
    
    /**
     * Load sites for a specific program
     */
    // Normalizer for site response shape
    function getSitesFromResponse(response) {
        if (!response || !response.success) return [];
        if (response.data && Array.isArray(response.data.sites)) return response.data.sites;
        if (Array.isArray(response.data)) return response.data;
        return [];
    }

    function loadSitesForProgram(program = null) {
        const selectedProgram = program || $('#rum-edit-program').val();
        if (!selectedProgram) {
            rumLog('loadSitesForProgram: no program provided/selected');
            return $.Deferred().resolve().promise();
        }
        
        rumGroup('loadSitesForProgram');
        rumLog('Requesting sites for program:', selectedProgram);
        
        return $.ajax({
            url: rum_user_management.ajax_url,
            type: 'POST',
            data: {
                action: 'rum_get_sites_for_program_user_management',
                program: selectedProgram,
                nonce: rum_user_management.nonce
            },
            success: function(response) {
                rumLog('Sites response:', response);
                const $select = $('#rum-edit-sites');
                $select.empty().append('<option value="">-- Select Sites --</option>');
                const sites = getSitesFromResponse(response);
                if (sites.length > 0) {
                    sites.forEach(site => {
                        $select.append(`<option value="${site}">${site}</option>`);
                    });
                    rumLog('Populated sites select with', sites.length, 'sites');
                } else {
                    rumLog('No sites found for program:', selectedProgram);
                }
                




            },
            error: function(xhr, status, error) {
                rumLog('Failed to load sites for program:', error);
                rumLog('Response:', xhr.responseText);
            }
        });
        rumGroupEnd();
    }
    
    /**
     * Load parent's program for Site Supervisor
     */
    function loadParentProgram(parentId) {
        rumGroup('loadParentProgram');
        rumLog('Requesting program for parentId:', parentId);
        return $.ajax({
            url: rum_user_management.ajax_url,
            type: 'POST',
            data: {
                action: 'rum_get_user_program',
                user_id: parentId,
                nonce: rum_user_management.nonce
            },
            success: function(response) {
                if (response.success && response.data.program) {
                    $('#rum-edit-program').val(response.data.program);
                    loadSitesForProgram(response.data.program);
                    rumLog('Set program from parent:', response.data.program);
                }
            },
            error: function() {
                rumLog('Failed to load parent program');
            }
        });
        rumGroupEnd();
    }
    
    /**
     * Load parent's program and site for Frontline Staff
     */
    function loadParentProgramAndSite(parentId) {
        rumGroup('loadParentProgramAndSite');
        rumLog('Requesting program and sites for parentId:', parentId);
        return $.ajax({
            url: rum_user_management.ajax_url,
            type: 'POST',
            data: {
                action: 'rum_get_user_program_and_sites',
                user_id: parentId,
                nonce: rum_user_management.nonce
            },
            success: function(response) {
                if (response.success) {
                    if (response.data.program) {
                        $('#rum-edit-program').val(response.data.program);
                        rumLog('Set program from parent:', response.data.program);
                    }
                    if (response.data.sites && response.data.sites.length > 0) {
                        // For Frontline Staff, they inherit the first site from their parent
                        $('#rum-edit-sites').val([response.data.sites[0]]);
                        rumLog('Set site from parent:', response.data.sites[0]);
                    }
                }
            },
            error: function() {
                rumLog('Failed to load parent program and site');
            }
        });
        rumGroupEnd();
    }
    
    /**
     * Load user data and populate modal
     */
    function loadUserData(userId, userName) {
        rumGroup('loadUserData');
        rumLog('Start', { userId, userName });
        // Show loading state
        $('#rum-modal-title').text('Loading...');
        $('#rum-edit-user-modal').show();
        
        // Get current user data from the table row
        const $row = $(`.rum-edit-user-btn[data-user-id="${userId}"]`).closest('tr');
        const $cells = $row.find('td');
        
        // Extract current values from table cells
        const currentRole = $cells.eq(1).text().trim();
        const currentProgram = $cells.eq(2).text().trim();
        const currentSites = $cells.eq(3).text().trim();
        const currentParent = $cells.eq(4).text().trim();
        rumLog('Current values from table', { currentRole, currentProgram, currentSites, currentParent });
        
        // Populate modal form
        $('#rum-edit-user-id').val(userId);
        $('#rum-modal-title').text(`Edit User: ${userName}`);
        
        // Map current role to new role system
        let newRole = '';
        if (currentRole.toLowerCase().includes('data') || currentRole.toLowerCase().includes('viewer')) {
            newRole = 'data-viewer';
        } else if (currentRole.toLowerCase().includes('program') || currentRole.toLowerCase().includes('leader')) {
            newRole = 'program-leader';
        } else if (currentRole.toLowerCase().includes('supervisor')) {
            newRole = 'site-supervisor';
        } else if (currentRole.toLowerCase().includes('frontline') || currentRole.toLowerCase().includes('staff')) {
            newRole = 'frontline-staff';
        } else {
            // Default to data-viewer for unknown roles
            newRole = 'data-viewer';
        }
        rumLog('Mapped role', { currentRole, newRole });
        
        // Set role and trigger role change handler
        $('#rum-edit-role').val(newRole);
        
        // Set program if not "Not set"
        if (currentProgram !== 'Not set') {
            $('#rum-edit-program').val(currentProgram);
            rumLog('Set program in modal', currentProgram);
        }
        
        // Set sites if not "Not set"
        if (currentSites !== 'Not set') {
            const sites = currentSites.split(',').map(site => site.trim());
            // We'll set these after the role change handler populates the sites dropdown
            window.currentUserSites = sites;
            rumLog('Will select sites after populate', sites);
        }
        
        // Set parent user if not "No parent"
        if (currentParent !== 'No parent') {
            // We'll set this after the role change handler populates the parent dropdown
            window.currentUserParent = currentParent;
            rumLog('Will select parent after populate', currentParent);
        }
        
        // Call handleRoleChange to show/hide fields based on the loaded role
        handleRoleChange();
        
        // Chain async population without timeouts
        const roleNow = $('#rum-edit-role').val();
        let chain = $.Deferred().resolve().promise();

        // If we have a program already, load sites then select
        if (currentProgram && currentProgram !== 'Not set') {
            chain = chain.then(() => loadSitesForProgram(currentProgram)).then(() => {
                if (window.currentUserSites) {
                    window.currentUserSites.forEach(site => {
                        $(`#rum-edit-sites option[value="${site}"]`).prop('selected', true);
                    });
                    rumLog('Sites selected after populate');
                    window.currentUserSites = null;
                }
            });
        }

        // If a parent is expected, load parents then select and hydrate program/sites
        if (window.currentUserParent && (roleNow === 'site-supervisor' || roleNow === 'frontline-staff')) {
            const parentRoleNeeded = roleNow === 'site-supervisor' ? 'program-leader' : 'site-supervisor';
            chain = chain.then(() => loadParentUsers(parentRoleNeeded)).then(() => {
                let selectedParentId = null;
                $('#rum-edit-parent option').each(function() {
                    if ($(this).text() === window.currentUserParent) {
                        $(this).prop('selected', true);
                        selectedParentId = $(this).val();
                        return false;
                    }
                });
                rumLog('Parent selected after populate');
                window.currentUserParent = null;
                if (selectedParentId) {
                    if (roleNow === 'site-supervisor') {
                        return loadParentProgram(selectedParentId).then(() => {
                            const programVal = $('#rum-edit-program').val();
                            if (programVal) {
                                return loadSitesForProgram(programVal);
                            }
                        });
                    } else {
                        return loadParentProgramAndSite(selectedParentId);
                    }
                }
            }).then(() => {
                if (window.currentUserSites) {
                    window.currentUserSites.forEach(site => {
                        $(`#rum-edit-sites option[value="${site}"]`).prop('selected', true);
                    });
                    rumLog('Sites selected after parent hydrate');
                    window.currentUserSites = null;
                }
            });
        }

        chain.always(() => {
            rumGroupEnd();
        });
        rumGroupEnd();
    }
    
    /**
     * Save user changes
     */
    function saveUserChanges() {
        rumGroup('saveUserChanges');
        const $saveBtn = $('#rum-save-user-changes');
        const originalText = $saveBtn.text();
        
        // Validate form based on role
        if (!validateForm()) {
            rumLog('Validation failed');
            rumGroupEnd();
            return;
        }
        
        // Show loading state
        $saveBtn.prop('disabled', true).text('Saving...');
        
        // Get form data
        const formData = {
            action: 'rum_update_user_all_fields',
            nonce: rum_user_management.nonce,
            user_id: $('#rum-edit-user-id').val(),
            role: $('#rum-edit-role').val(),
            program: $('#rum-edit-program').val(),
            sites: $('#rum-edit-sites').val() || [],
            parent: $('#rum-edit-parent').val()
        };
        rumLog('Submitting formData', formData);
        
        // Send AJAX request
        $.ajax({
            url: rum_user_management.ajax_url,
            type: 'POST',
            data: formData,
            success: function(response) {
                if (response.success) {
                    // Update table row with new values
                    updateTableRow(formData.user_id, response.data.display_values);
                    rumLog('Update success', response.data);
                    
                    // Show success message
                    showNotification(response.data.message, 'success');
                    
                    // Close modal
                    closeModal();

                    // Reload page after a short delay to reflect all changes (filters, counts, etc.)
                    setTimeout(function() {
                        window.location.reload();
                    }, 600);
                } else {
                    showNotification(response.data || 'Update failed', 'error');
                    rumLog('Update failed', response);
                }
            },
            error: function(xhr, status, error) {
                rumLog('AJAX Error:', status, error);
                let errorMessage = 'Error updating user data. Please try again.';
                
                try {
                    const errorResponse = JSON.parse(xhr.responseText);
                    if (errorResponse.data) {
                        errorMessage = errorResponse.data;
                    }
                } catch (e) {
                    rumLog('Could not parse error response');
                }
                
                showNotification(errorMessage, 'error');
            },
            complete: function() {
                $saveBtn.prop('disabled', false).text(originalText);
                rumGroupEnd();
            }
        });
    }
    
    /**
     * Validate form based on role requirements
     */
    function validateForm() {
        rumGroup('validateForm');
        const role = $('#rum-edit-role').val();
        const parent = $('#rum-edit-parent').val();
        const program = $('#rum-edit-program').val();
        const sites = $('#rum-edit-sites').val() || [];
        rumLog('Inputs', { role, parent, program, sites });
        
        if (!role) {
            showNotification('Please select a role.', 'error');
            rumLog('Validation: missing role');
            rumGroupEnd();
            return false;
        }
        
        switch (role) {
            case 'data-viewer':
                // Data Viewer: No validation needed for parent, program, or sites
                rumLog('Validation: data-viewer OK');
                break;
                
            case 'program-leader':
                // Program Leader: Must have program, can have multiple sites
                if (!program) {
                    showNotification('Program Leaders must be assigned to a program.', 'error');
                    rumLog('Validation failed: program-leader missing program');
                    rumGroupEnd();
                    return false;
                }
                rumLog('Validation: program-leader OK');
                break;
                
            case 'site-supervisor':
                // Site Supervisor: Must have parent, inherit program, must have one site
                if (!parent) {
                    showNotification('Site Supervisors must select a parent user.', 'error');
                    rumLog('Validation failed: site-supervisor missing parent');
                    rumGroupEnd();
                    return false;
                }
                if (!program) {
                    showNotification('Site Supervisors must have a program assigned.', 'error');
                    rumLog('Validation failed: site-supervisor missing program');
                    rumGroupEnd();
                    return false;
                }
                if (sites.length === 0) {
                    showNotification('Site Supervisors must be assigned to at least one site.', 'error');
                    rumLog('Validation failed: site-supervisor no sites');
                    rumGroupEnd();
                    return false;
                }
                if (sites.length > 1) {
                    showNotification('Site Supervisors can only be assigned to one site.', 'error');
                    rumLog('Validation failed: site-supervisor too many sites');
                    rumGroupEnd();
                    return false;
                }
                rumLog('Validation: site-supervisor OK');
                break;
                
            case 'frontline-staff':
                // Frontline Staff: Must have parent, inherit program and site
                if (!parent) {
                    showNotification('Frontline Staff must select a parent user.', 'error');
                    rumLog('Validation failed: frontline-staff missing parent');
                    rumGroupEnd();
                    return false;
                }
                if (!program) {
                    showNotification('Frontline Staff must have a program assigned.', 'error');
                    rumLog('Validation failed: frontline-staff missing program');
                    rumGroupEnd();
                    return false;
                }
                if (sites.length === 0) {
                    showNotification('Frontline Staff must be assigned to at least one site.', 'error');
                    rumLog('Validation failed: frontline-staff no sites');
                    rumGroupEnd();
                    return false;
                }
                if (sites.length > 1) {
                    showNotification('Frontline Staff can only be assigned to one site.', 'error');
                    rumLog('Validation failed: frontline-staff too many sites');
                    rumGroupEnd();
                    return false;
                }
                rumLog('Validation: frontline-staff OK');
                break;
        }
        
        rumGroupEnd();
        return true;
    }
    
    /**
     * Update table row with new values
     */
    function updateTableRow(userId, displayValues) {
        rumLog('updateTableRow', { userId, displayValues });
        const $row = $(`.rum-edit-user-btn[data-user-id="${userId}"]`).closest('tr');
        const $cells = $row.find('td');
        
        // Update role cell
        $cells.eq(1).html(displayValues.role);
        
        // Update program cell
        $cells.eq(2).html(displayValues.program);
        
        // Update sites cell
        $cells.eq(3).html(displayValues.sites);
        
        // Update parent cell
        $cells.eq(4).html(displayValues.parent);
    }
    
    /**
     * Close modal
     */
    function closeModal() {
        rumLog('closeModal');
        $('#rum-edit-user-modal').hide();
        $('#rum-edit-user-form')[0].reset();
    }
    
    /**
     * Apply filters and update the users table
     */
    function applyFilters() {
        rumGroup('applyFilters');
        const filters = {
            filter_role: $('#filter_role').val(),
            filter_program: $('#filter_program').val(),
            filter_site: $('#filter_site').val()
        };
        rumLog('Applying filters', filters);
        
        // Update URL with filter parameters
        updateURL(filters);
        
        // Reload the page to show filtered results
        location.reload();
        rumGroupEnd();
    }
    
    /**
     * Clear all filters
     */
    function clearFilters() {
        rumLog('clearFilters');
        $('#filter_role').val('');
        $('#filter_program').val('');
        $('#filter_site').val('');
        
        
        // Reload the page
        location.reload();
    }
    
    /**
     * Export users to CSV
     */
    function exportUsers() {
        rumGroup('exportUsers');
        const filters = {
            filter_role: $('#filter_role').val(),
            filter_program: $('#filter_program').val(),
            filter_site: $('#filter_site').val()
        };
        rumLog('Export with filters', filters);
        
        // Create a temporary form to submit export request via POST
        const form = $('<form>', {
            method: 'POST',
            action: rum_user_management.ajax_url,
            target: '_blank'
        });
        
        // Add action and nonce as hidden fields
        form.append($('<input>', {
            type: 'hidden',
            name: 'action',
            value: 'rum_export_users'
        }));
        
        form.append($('<input>', {
            type: 'hidden',
            name: 'nonce',
            value: rum_user_management.nonce
        }));
        
        // Add filter data as hidden fields
        Object.keys(filters).forEach(key => {
            if (filters[key]) {
                form.append($('<input>', {
                    type: 'hidden',
                    name: key,
                    value: filters[key]
                }));
            }
        });
        
        // Submit form
        $('body').append(form);
        form.submit();
        form.remove();
        
        // Show success message
        showNotification(rum_user_management.strings.export_success, 'success');
        rumGroupEnd();
    }
    
    /**
     * Update URL with filter parameters
     */
    function updateURL(filters) {
        rumLog('updateURL called with', filters);
        const url = new URL(window.location);
        
        // Clear existing filter parameters
        Object.keys(filters).forEach(key => {
            url.searchParams.delete(key);
        });
        
        // Add new filter parameters
        Object.keys(filters).forEach(key => {
            if (filters[key]) {
                url.searchParams.set(key, filters[key]);
            }
        });
        
        // Update URL without reloading
        window.history.pushState({}, '', url);
        rumLog('URL updated to', url.toString());
    }
    
    /**
     * Show notification message
     */
    function showNotification(message, type = 'info') {
        rumLog('showNotification', { type, message });
        // Create notification element
        const notification = $('<div>', {
            class: 'notice notice-' + type + ' is-dismissible',
            html: '<p>' + message + '</p>'
        });
        
        // Add to page
        $('.wrap h1').after(notification);
        
        // Auto-dismiss after 5 seconds
        setTimeout(function() {
            notification.fadeOut(300, function() {
                $(this).remove();
            });
        }, 5000);
        
        // Handle dismiss button
        notification.find('.notice-dismiss').on('click', function() {
            notification.fadeOut(300, function() {
                $(this).remove();
            });
        });
    }
    
    /**
     * Handle dynamic site filtering based on program selection
     */
    $('#filter_program').on('change', function() {
        const selectedProgram = $(this).val();
        const siteSelect = $('#filter_site');
        
        if (selectedProgram) {
            // Filter sites based on selected program
            $.ajax({
                url: rum_user_management.ajax_url,
                type: 'POST',
                data: {
                    action: 'rum_get_sites_for_program_user_management',
                    program: selectedProgram,
                    nonce: rum_user_management.nonce
                },
                success: function(response) {
                    if (response.success && response.data.sites) {
                        siteSelect.append('<option value="">All Sites</option>');
                        
                        response.data.sites.forEach(site => {
                            siteSelect.append('<option value="' + site + '">' + site + '</option>');
                        });
                    }
                },
                error: function() {
                    rumLog('Failed to load sites for program');
                }
            });
        } else {
            // Reset to all sites
            siteSelect.append('<option value="">All Sites</option>');
            
            // Reload all sites
            $.ajax({
                url: rum_user_management.ajax_url,
                type: 'POST',
                data: {
                    action: 'rum_get_all_sites',
                    nonce: rum_user_management.nonce
                },
                success: function(response) {
                    if (response.success && response.data.sites) {
                        response.data.sites.forEach(site => {
                            siteSelect.append('<option value="' + site + '">' + site + '</option>');
                        });
                    }
                }
            });
        }
    });
    
    /**
     * Handle pagination clicks
     */
    $(document).on('click', '.rum-pagination .page-numbers', function(e) {
        e.preventDefault();
        
        const page = $(this).text();
        if (page === 'Previous' || page === 'Next') {
            // Handle previous/next navigation
            const currentPage = parseInt($('.rum-pagination .current').text());
            const newPage = page === 'Previous' ? currentPage - 1 : currentPage + 1;
            
            if (newPage > 0) {
                updateURL({ paged: newPage });
                location.reload();
            }
        } else {
            // Handle specific page number
            updateURL({ paged: page });
            location.reload();
        }
    });
    
    /**
     * Handle keyboard shortcuts
     */
    $(document).on('keydown', function(e) {
        // Ctrl/Cmd + F to focus on search
        if ((e.ctrlKey || e.metaKey) && e.key === 'f') {
            e.preventDefault();
            $('#filter_role').focus();
        }
        
        // Ctrl/Cmd + E to export
        if ((e.ctrlKey || e.metaKey) && e.key === 'e') {
            e.preventDefault();
            exportUsers();
        }
        
        // Escape to clear filters
        if (e.key === 'Escape') {
            clearFilters();
        }
    });

    // Handle View button to open descendants modal
    $(document).on('click', '.rum-view-user-btn', function() {
        const userId = $(this).data('user-id');
        const userName = $(this).data('user-name');
        openDescendantsModal(userId, userName);
    });

    function openDescendantsModal(userId, userName) {
        $('#rum-view-modal-title').text(`Descendants: ${userName}`);
        const $modal = $('#rum-view-descendants-modal');
        const $container = $('#rum-descendants-container');
        $container.html('<div class="rum-loading">' + rum_user_management.strings.loading + '</div>');
        $modal.show();

        $.ajax({
            url: rum_user_management.ajax_url,
            type: 'POST',
            data: {
                action: 'rum_get_user_descendants',
                nonce: rum_user_management.nonce,
                user_id: userId
            },
            success: function(response) {
                if (response.success) {
                    const tree = response.data.tree || [];
                    const html = renderDescendantsTree(tree);
                    $container.html(html || '<p>No descendants.</p>');
                } else {
                    $container.html('<p>' + (response.data || 'Failed to load descendants') + '</p>');
                }
            },
            error: function(xhr) {
                $container.html('<p>Error loading descendants.</p>');
            }
        });
    }

    // Close descendants modal
    $(document).on('click', '#rum-close-view-modal, #rum-view-descendants-modal .rum-modal-close', function() {
        $('#rum-view-descendants-modal').hide();
    });

    function renderDescendantsTree(nodes, level = 0) {
        if (!nodes || nodes.length === 0) return '';
        let html = '<ul class="rum-tree rum-level-' + level + '">';
        nodes.forEach(node => {
            const role = node.role ? node.role : '';
            const program = node.program ? node.program : '';
            const siteText = node.sites && node.sites.length ? node.sites.join(', ') : '';
            html += '<li>';
            html += '<div class="rum-tree-item" style="margin-left:' + (level * 16) + 'px">';
            html += '<strong>' + escapeHtml(node.name) + '</strong>';
            html += '<div class="rum-tree-meta">';
            html += '<span class="rum-badge">' + escapeHtml(capitalize(role)) + '</span>';
            if (program) html += '<span class="rum-meta">Program: ' + escapeHtml(program) + '</span>';
            if (siteText) html += '<span class="rum-meta">Site: ' + escapeHtml(siteText) + '</span>';
            html += '</div>';
            html += '</div>';
            if (node.children && node.children.length) {
                html += renderDescendantsTree(node.children, level + 1);
            }
            html += '</li>';
        });
        html += '</ul>';
        return html;
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str).replace(/[&<>"]+/g, function(s) {
            switch (s) {
                case '&': return '&amp;';
                case '<': return '&lt;';
                case '>': return '&gt;';
                case '"': return '&quot;';
                default: return s;
            }
        });
    }

    function capitalize(str) {
        if (!str) return '';
        return str.charAt(0).toUpperCase() + str.slice(1);
    }

    // Remove debug/test handlers if present
    $(document).off('click', '#rum-debug-roles');
    $(document).off('click', '#rum-test-ajax');
});