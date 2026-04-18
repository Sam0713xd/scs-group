<?php
// dashboard.php - VERSIÓN SIMPLIFICADA
require_once __DIR__ . '/../../config/paths.php';
 $base_path = getBasePath();
require_once __DIR__ . '/../../includes/session_init.php';

requireLogin(); // Solo verificar que esté logueado

// Obtener información del usuario
$current_user = getCurrentUser();
if (!$current_user) {
    header("Location: ../../index.php");
    exit();
}

$user_id = $current_user['id'];
$user_nombre = $current_user['nombre'];
$user_rol = $current_user['rol'];

// Conexión a base de datos
require_once __DIR__ . '/../../config/database.php';
$database = new Database();
$pdo = $database->getConnection();

// Obtener servicios activos
$servicios = [];
try {
    $stmt = $pdo->query("SELECT * FROM servicios WHERE estado = 'activo' ORDER BY creado_en DESC LIMIT 4");
    $servicios = $stmt->fetchAll();
} catch(PDOException $e) {
    error_log("Error obteniendo servicios: " . $e->getMessage());
}

// Obtener testimonios aprobados
$testimonios = [];
try {
    $stmt = $pdo->query("SELECT * FROM testimonios WHERE aprobado = 1 ORDER BY created_at DESC LIMIT 3");
    $testimonios = $stmt->fetchAll();
} catch(PDOException $e) {
    error_log("Error obteniendo testimonios: " . $e->getMessage());
}

// Incluir header
include __DIR__ . '/../../partials/header.php';
?>

<style>
    .read-more-content {
        display: none;
    }
    .read-more-toggle.active + .read-more-content {
        display: block;
    }
    .hero-features {
        margin: 20px 0;
    }
    .feature-item {
        padding: 8px 0;
        border-bottom: 1px solid #eee;
    }
    .service-card {
        transition: transform 0.3s;
        height: 100%;
    }
    .service-card:hover {
        transform: translateY(-10px);
    }
    .partner-logo {
        text-align: center;
        padding: 20px;
    }
    .partner-logo img {
        max-height: 60px;
        margin-bottom: 10px;
    }
    .testimonial-card {
        background: white;
        padding: 30px;
        border-radius: 10px;
        box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        margin: 20px 0;
    }
    .rating {
        color: #ffc107;
        margin-bottom: 10px;
    }
    .btn-contact {
        background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);
        color: white;
        padding: 12px 30px;
        border-radius: 50px;
        font-weight: 600;
        border: none;
        display: inline-block;
        text-decoration: none;
    }
    .btn-contact:hover {
        color: white;
        transform: translateY(-2px);
        box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        text-decoration: none;
    }
    .user-badge {
        display: inline-block;
        padding: 3px 10px;
        border-radius: 12px;
        font-size: 12px;
        font-weight: bold;
        margin-left: 10px;
    }
    .badge-admin { background: #dc3545; color: white; }
    .badge-supervisor { background: #ffc107; color: #212529; }
    .badge-trabajador { background: #17a2b8; color: white; }
    .badge-usuario { background: #6c757d; color: white; }

    
</style>

        <section class="slider_section position-relative">
            <div id="carouselExampleControls" class="carousel slide" data-ride="carousel">
                <div class="carousel-inner">
                    <div class="carousel-item active">
                        <div class="slider_item-box layout_padding2">
                            <div class="container">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="img-box">
                                            <img src="images/construction-team.jpg" alt="Equipo SCS" class="img-fluid rounded">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="detail-box">
                                            <h1>SCS GROUP<br>Albañilería &<br><span>Remodelaciones</span></h1>
                                            <p>Más de 15 años transformando hogares y negocios en Indiana con calidad y compromiso familiar.</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="carousel-item">
                        <div class="slider_item-box layout_padding2">
                            <div class="container">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="img-box">
                                            <img src="images/remodelation-project.jpg" alt="Proyecto Remodelación" class="img-fluid rounded">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="detail-box">
                                            <h1>Socios de<br><span>Constructoras Líderes</span></h1>
                                            <p>Trabajamos con Beazer, Fischer, ONYX, Dr Horton y Pulte.</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="container">
                    <div class="slider_nav-box">
                        <div class="btn-box">
                            <a href="contact.php" class="btn-contact">Solicitar Presupuesto</a>
                            <hr>
                        </div>
                        <div class="custom_carousel-control">
                            <a class="carousel-control-prev" href="#carouselExampleControls" role="button" data-slide="prev">
                                <span class="sr-only">Anterior</span>
                            </a>
                            <a class="carousel-control-next" href="#carouselExampleControls" role="button" data-slide="next">
                                <span class="sr-only">Siguiente</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <div class="bg">
        <section class="about_section layout_padding">
            <div class="container">
                <div class="custom_heading-container">
                    <h3>NUESTRA EMPRESA FAMILIAR</h3>
                </div>
                <p class="text-center">Fundada y dirigida por William Sánchez y Gloria Ibarra Laureano</p>
                <div class="img-box layout_padding2">
                    <img src="images/william-gloria.jpg" alt="Fundadores SCS" class="img-fluid rounded">
                </div>
                <div class="about-content mt-4">
                    <p><strong>SCS Group</strong> es una empresa familiar con más de 15 años de experiencia especializada en albañilería y remodelaciones en Indiana. Nuestro enfoque combina la tradición del trabajo artesanal con las técnicas modernas de construcción.</p>
                    <div class="read-more-content" id="about-more">
                        <p>Como proveedores oficiales de constructoras líderes como <strong>Beazer Homes</strong>, <strong>Fischer Homes</strong>, <strong>ONYX</strong>, <strong>Dr Horton</strong> y <strong>Pulte Homes</strong>, mantenemos los más altos estándares de calidad y profesionalismo en cada proyecto.</p>
                        <p>William Sánchez, con su experiencia de 25 años en construcción, supervisa personalmente cada obra, mientras que Gloria Ibarra se encarga de la gestión y relaciones con clientes, asegurando una experiencia completa y satisfactoria.</p>
                        <p>Nuestro compromiso con la excelencia nos ha permitido construir una sólida reputación basada en la transparencia, puntualidad y resultados excepcionales.</p>
                    </div>
                </div>
            </div>
            <div class="container">
                <div class="btn-box">
                    <a href="javascript:void(0)" class="read-more-toggle btn-contact" data-target="#about-more">
                        Leer más
                    </a>
                    <hr>
                </div>
            </div>
        </section>

        <section class="service_section layout_padding-bottom">
            <div class="container">
                <div class="custom_heading-container">
                    <h3>NUESTROS SERVICIOS</h3>
                </div>
                <p class="text-center mb-4">Soluciones integrales para construcción y remodelación</p>
                <div class="service_container">
                    <div class="row">
                        <?php if (!empty($servicios)): ?>
                            <?php foreach($servicios as $index => $servicio): ?>
                                <div class="col-md-3 mb-4">
                                    <div class="card service-card h-100">
                                        <img src="<?php echo htmlspecialchars($servicio['imagen']); ?>" class="card-img-top" alt="<?php echo htmlspecialchars($servicio['nombre']); ?>">
                                        <div class="card-body">
                                            <h5 class="card-title"><?php echo htmlspecialchars($servicio['nombre']); ?></h5>
                                            <p class="card-text"><?php echo substr(htmlspecialchars($servicio['descripcion']), 0, 100); ?>...</p>
                                            <div class="read-more-content" id="service-<?php echo $servicio['id']; ?>">
                                                <p><?php echo htmlspecialchars($servicio['descripcion']); ?></p>
                                                <p><strong>Precio desde:</strong> $<?php echo number_format($servicio['precio'], 2); ?></p>
                                            </div>
                                            <a href="javascript:void(0)" class="read-more-toggle btn btn-sm btn-outline-primary" data-target="#service-<?php echo $servicio['id']; ?>">
                                                Leer más
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="col-12">
                                <p class="text-center">No hay servicios disponibles</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>

        <section class="partners_section layout_padding">
            <div class="container">
                <div class="custom_heading-container">
                    <h3>CONSTRUCTORAS ASOCIADAS</h3>
                </div>
                <div class="row justify-content-center">
                    <div class="col-md-2 col-sm-4 partner-logo">
                        <i class="fas fa-building fa-3x mb-3 text-primary"></i>
                        <p>Beazer Homes</p>
                    </div>
                    <div class="col-md-2 col-sm-4 partner-logo">
                        <i class="fas fa-home fa-3x mb-3 text-primary"></i>
                        <p>Fischer Homes</p>
                    </div>
                    <div class="col-md-2 col-sm-4 partner-logo">
                        <i class="fas fa-city fa-3x mb-3 text-primary"></i>
                        <p>ONYX</p>
                    </div>
                    <div class="col-md-2 col-sm-4 partner-logo">
                        <i class="fas fa-hard-hat fa-3x mb-3 text-primary"></i>
                        <p>Dr Horton</p>
                    </div>
                    <div class="col-md-2 col-sm-4 partner-logo">
                        <i class="fas fa-tools fa-3x mb-3 text-primary"></i>
                        <p>Pulte Homes</p>
                    </div>
                </div>
            </div>
        </section>

        <section class="testimonials_section layout_padding">
            <div class="container">
                <div class="custom_heading-container">
                    <h3>TESTIMONIOS DE CLIENTES</h3>
                </div>
                <div class="row">
                    <?php if (!empty($testimonios)): ?>
                        <?php foreach($testimonios as $testimonio): ?>
                            <div class="col-md-4 mb-4">
                                <div class="testimonial-card">
                                    <div class="rating">
                                        <?php for($i = 1; $i <= 5; $i++): ?>
                                            <?php if($i <= $testimonio['calificacion']): ?>
                                                <i class="fas fa-star"></i>
                                            <?php else: ?>
                                                <i class="far fa-star"></i>
                                            <?php endif; ?>
                                        <?php endfor; ?>
                                    </div>
                                    <p class="testimonial-text">"<?php echo htmlspecialchars($testimonio['testimonio']); ?>"</p>
                                    <div class="client-info">
                                        <strong><?php echo htmlspecialchars($testimonio['cliente_nombre']); ?></strong><br>
                                        <small><?php echo htmlspecialchars($testimonio['cliente_ciudad']); ?></small>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="col-12">
                            <div class="testimonial-card">
                                <p>"SCS Group transformó nuestra cocina completamente. Profesionales y puntuales."</p>
                                <div class="client-info">
                                    <strong>María González</strong><br>
                                    <small>Indianápolis, IN</small>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <div class="custom_heading-container text-center mb-4">
    <h3 class="section-title">SOLICITE SU PRESUPUESTO</h3>
    </div>

            <div class="container">
                <div class="row">
                    <div class="col-md-8 mx-auto">
                        <form action="submit_contact.php" method="POST" class="p-4 bg-light rounded">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <input type="text" name="nombre" class="form-control" placeholder="Nombre completo" required value="<?php echo htmlspecialchars($user_nombre); ?>">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <input type="email" name="email" class="form-control" placeholder="Email" required>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <input type="tel" name="telefono" class="form-control" placeholder="Teléfono" required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <select name="servicio" class="form-control" required>
                                            <option value="">Seleccione servicio</option>
                                            <option value="albanileria">Albañilería</option>
                                            <option value="remodelacion">Remodelación</option>
                                            <option value="reparacion">Reparaciones</option>
                                            <option value="ampliacion">Ampliaciones</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <textarea name="mensaje" class="form-control" rows="4" placeholder="Describa su proyecto" required></textarea>
                            </div>
                            <div class="text-center">
                                <button type="submit" class="btn btn-primary btn-contact"> ENVIAR SOLICITUD </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </section>
    </div>

<?php
// Incluir footer
include __DIR__ . '/../../partials/footer.php';
?>