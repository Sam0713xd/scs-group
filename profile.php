// js/permissions.js
// Sistema de Permisos en el Frontend

let userPermissions = {
    canEdit: false,
    canViewCheques: false,
    canViewPhotos: false,
    canManageUsers: false,
    canManageServices: false,
    canManageCalendar: false,
    canViewReports: false,
    isAdmin: false,
    isSupervisor: false,
    isWorker: false,
    isUsuario: false
};

// Cargar permisos del usuario actual
function loadUserPermissions() {
    fetch('../api/users.php?action=get_current_user_permissions')
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                userPermissions = data.permissions;
                setupUIBasedOnPermissions();
            }
        })
        .catch(error => console.error('Error loading permissions:', error));
}

// Configurar la interfaz según los permisos
function setupUIBasedOnPermissions() {
    // Ocultar elementos que el usuario no puede ver
    document.querySelectorAll('[data-permission]').forEach(element => {
        const permission = element.getAttribute('data-permission');
        if (!userPermissions[permission]) {
            element.style.display = 'none';
        }
    });
    
    // Deshabilitar botones que el usuario no puede usar
    document.querySelectorAll('[data-action]').forEach(element => {
        const action = element.getAttribute('data-action');
        if (!userPermissions[`can_${action}`]) {
            element.disabled = true;
        }
    });
    
    // Ocultar secciones completas basadas en permisos
    document.querySelectorAll('[data-section]').forEach(element => {
        const section = element.getAttribute('data-section');
        if (!userPermissions[`can_${section}`]) {
            element.style.display = 'none';
        }
    });
}

// Verificar si el usuario tiene un permiso específico
function hasPermission(permission) {
    return userPermissions[permission] || false;
}

// Verificar si el usuario puede realizar una acción específica
function canPerformAction(action) {
    return userPermissions[`can_${action}`] || false;
}

// Mostrar/Ocultar elementos basados en rol
function toggleElementsByRole() {
    // Elementos solo para admin
    document.querySelectorAll('[data-role="admin"]').forEach(element => {
        element.style.display = userPermissions.isAdmin ? '' : 'none';
    });
    
    // Elementos para admin y supervisor
    document.querySelectorAll('[data-roles="admin,supervisor"]').forEach(element => {
        element.style.display = (userPermissions.isAdmin || userPermissions.isSupervisor) ? '' : 'none';
    });
    
    // Elementos para todos excepto usuario básico
    document.querySelectorAll('[data-min-level="25"]').forEach(element => {
        element.style.display = (userPermissions.level >= 25) ? '' : 'none';
    });
}

// Ejecutar al cargar la página
document.addEventListener('DOMContentLoaded', function() {
    loadUserPermissions();
});

// Exportar funciones para uso global
window.Permissions = {
    hasPermission,
    canPerformAction,
    loadUserPermissions,
    toggleElementsByRole
};