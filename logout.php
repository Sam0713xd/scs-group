<?php
// services_crud.php
require_once 'includes/session_init.php';
requireRole('admin');

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die("ID de servicio no válido");
}

$service_id = intval($_GET['id']);

require_once 'config/database.php';
$database = new Database();
$pdo = $database->getConnection();

// Obtener información del servicio
$stmt = $pdo->prepare("SELECT * FROM servicios WHERE id = ?");
$stmt->execute([$service_id]);
$servicio = $stmt->fetch();

if (!$servicio) {
    die("Servicio no encontrado");
}
?>
<form method="POST" action="service.php" id="editServiceForm">
    <input type="hidden" name="action" value="update_service">
    <input type="hidden" name="servicio_id" value="<?php echo $servicio['id']; ?>">
    
    <div class="row">
        <div class="col-md-6 mb-3">
            <label class="form-label">Nombre del Servicio *</label>
            <input type="text" name="nombre" class="form-control" 
                   value="<?php echo htmlspecialchars($servicio['nombre']); ?>" required>
        </div>
        
        <div class="col-md-6 mb-3">
            <label class="form-label">Categoría</label>
            <input type="text" name="categoria" class="form-control" 
                   value="<?php echo htmlspecialchars($servicio['categoria'] ?? ''); ?>">
        </div>
        
        <div class="col-md-6 mb-3">
            <label class="form-label">Precio ($) *</label>
            <input type="number" name="precio" class="form-control" step="0.01" min="0" 
                   value="<?php echo $servicio['precio']; ?>" required>
        </div>
        
        <div class="col-md-6 mb-3">
            <label class="form-label">Estado</label>
            <select name="estado" class="form-control">
                <option value="activo" <?php echo $servicio['estado'] == 'activo' ? 'selected' : ''; ?>>Activo</option>
                <option value="inactivo" <?php echo $servicio['estado'] == 'inactivo' ? 'selected' : ''; ?>>Inactivo</option>
            </select>
        </div>
        
        <div class="col-md-12 mb-3">
            <label class="form-label">URL de Imagen</label>
            <input type="url" name="imagen" class="form-control" 
                   value="<?php echo htmlspecialchars($servicio['imagen'] ?? ''); ?>">
        </div>
        
        <div class="col-12 mb-3">
            <label class="form-label">Descripción</label>
            <textarea name="descripcion" class="form-control" rows="3"><?php echo htmlspecialchars($servicio['descripcion'] ?? ''); ?></textarea>
        </div>
        
        <div class="col-12 mb-3">
            <label class="form-label">Características (una por línea)</label>
            <textarea name="caracteristicas" class="form-control" rows="4"><?php echo htmlspecialchars($servicio['caracteristicas'] ?? ''); ?></textarea>
        </div>
        
        <div class="col-12">
            <button type="submit" class="btn btn-success">
                <i class="fas fa-save"></i> Guardar Cambios
            </button>
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                Cancelar
            </button>
        </div>
    </div>
</form>

<script>
    document.getElementById('editServiceForm').addEventListener('submit', function(e) {
        const precio = parseFloat(this.querySelector('input[name="precio"]').value);
        if (precio <= 0) {
            e.preventDefault();
            alert('El precio debe ser mayor a 0');
            return false;
        }
        return true;
    });
</script>