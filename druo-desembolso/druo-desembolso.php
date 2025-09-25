<?php
/**
 * Plugin Name: DRUO Disbursement Integration
 * Description: Integra DRUO: formulario para desembolsos con conexión a la API. Shortcode: [druo_disbursement_form].
 * Version: 1.0
 * Author: Tu Equipo
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// --- REST API para desembolsos ---
add_action('rest_api_init', function () {
    register_rest_route('druo/v1', '/disbursement', array(
        'methods' => 'POST',
        'callback' => 'druo_create_disbursement',
        'permission_callback' => '__return_true'
    ));
});
function druo_create_disbursement( WP_REST_Request $request ) {
    $body = json_decode($request->get_body(), true);
    $user = $body['user'] ?? null;

    if ( empty($user) || !is_array($user) ) {
        return new WP_REST_Response(array('error' => 'Missing user object'), 400);
    }

    // --- Credenciales de producción ---
    $client_id = 'hlV3X49jqzMhmetBvM7feta571JeQ8bp';
    $client_secret = 'fUGJmfOH4slxKgXFb6jf0fkGcwz0o5nIwE7D7NTX6IjTOsDiKyruOyjRmEieUTd3';
    // -----------------------------------------------------

    // 1) Obtener token OAuth
    $token_res = wp_remote_post("https://auth.druo.com/oauth/token", array(
        'headers' => array('Content-Type' => 'application/json'),
        'body' => wp_json_encode(array(
            'client_id' => $client_id,
            'client_secret' => $client_secret,
            'audience' => "https://druo-merchant-api.com",
            'grant_type' => "client_credentials"
        )),
        'timeout' => 20
    ));
    if ( is_wp_error($token_res) ) return new WP_REST_Response(array('error' => $token_res->get_error_message()), 500);
    $token_body = json_decode(wp_remote_retrieve_body($token_res), true);
    if ( empty($token_body['access_token']) ) return new WP_REST_Response(array('error' => 'No access token', 'response'=>$token_body), 500);
    $access_token = $token_body['access_token'];

    // 2) Crear End User
    $user_res = wp_remote_post("https://api.druo.com/end-users/create", array(
        'headers' => array(
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer ' . $access_token
        ),
        'body' => wp_json_encode($user),
        'timeout' => 20
    ));
    if ( is_wp_error($user_res) ) return new WP_REST_Response(array('error' => $user_res->get_error_message()), 500);
    $user_body = json_decode(wp_remote_retrieve_body($user_res), true);
    if ( empty($user_body['end_user']) ) return new WP_REST_Response(array('error' => 'Error creating end_user', 'response' => $user_body), 500);
    $end_user = $user_body['end_user'];

    // 3) Crear connect link usando existing_end_user_id (UUID)
    $link_payload = array(
        'existing_end_user_id' => $end_user['uuid'],
        'intro_text' => "Conecta tu cuenta de manera segura.",
        'redirect_url' => "https://www.tucreditodirecto.com/paga-tu-cuota",
        'background_color' => "#cfcfcfff",         // fondo general
        'button_color' => "#EF25C0",               // color botón
        'button_text_color'=> "#FFFFFF",          // texto botón
        'content_box_text_color' => "#215F84",     // texto dentro del box
        'content_background_color' => "#F9F9F9"    // fondo del box central
      
    );

    $link_res = wp_remote_post("https://api.druo.com/connect/link/create", array(
        'headers' => array(
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer ' . $access_token
        ),
        'body' => wp_json_encode($link_payload),
        'timeout' => 20
    ));
    if ( is_wp_error($link_res) ) return new WP_REST_Response(array('error' => $link_res->get_error_message()), 500);
    $link_body = json_decode(wp_remote_retrieve_body($link_res), true);
    if ( empty($link_body['connect_link']) ) return new WP_REST_Response(array('error'=>'Error creating link','response'=>$link_body), 500);
    $connect_link = $link_body['connect_link'];

    return new WP_REST_Response(array('user' => $end_user, 'connect_link' => $connect_link), 200);
}
// --- Shortcode ---
add_shortcode('druo_disbursement_form', 'druo_disbursement_form_shortcode');
function druo_disbursement_form_shortcode($atts) {
    ob_start();
    ?>
  <!--Estilos-->
  <style>
    /* Formulario */
    .form-box {
      background: url("https://www.tucreditodirecto.com/wp-content/uploads/2025/09/Group-13.png") no-repeat center center; 
      background-size: cover;  
      padding: 20px 30px;
      border-radius: 20px;
      border: 4px solid #215F84; 
      box-shadow: 0 4px 10px rgba(15, 14, 29, 0.26);
      overflow: hidden;
      max-width: 600px;
    }
    .title {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between; 
      align-items: center;     
      text-align: left;   
      margin-bottom: 30px;
      font-family: "Open Sans", sans-serif;
      font-size: 20px; 
      font-weight: 700;
      color: #EF25C0;
      gap: 8px;
    }
    .title-content {
      display: flex;
      justify-content: center; 
      align-items: center; 
      gap: 1rem; 
    }
    form {
      font-family: "Open Sans", sans-serif;
      display: grid;
      background: #e7e7e71a;
      -webkit-backdrop-filter: blur(10px);
      backdrop-filter: blur(20px);
      border-radius: 15px; 
      border: 1px solid #D7D7D7; 
      padding: 40px; 
      grid-template-columns: repeat(2, 1fr);
      gap: 20px;
    }
    label {
      color: #fff;
      margin-bottom: 8px;
      font-size: 14px;
      font-weight: bold;
      display: block;
    }
    input, select, textarea {
      width: 100%;
      padding: 10px 15px;
      border: 1px solid #17C6B8;
      border-radius: 12px;
      background: #f5f5f5;
      font-size: 14px;
      box-sizing: border-box; /* asegura que el ancho respete el grid */
    }
    .full-width {
      grid-column: span 2;
    }
    /* --- Teléfono (código + número) --- */
    .full-width.number {
      display: flex;
      gap: 12px;
      grid-column: span 2; /* que ocupe todo el ancho */
    }
    .input-icon {
      flex: 0 0 90px; /* ancho fijo SOLO para el código */
      position: relative;
    }

    .input-icon svg {
      position: absolute;
      left: 8px;
      top: 50%;
      transform: translateY(-50%);
      pointer-events: none;
    }
    .input-icon input {
      width: 100%;
      padding: 10px 10px 10px 35px; 
      border: 1px solid #17C6B8;
      border-radius: 12px;
      background: #f5f5f5;
      font-size: 14px;
    }
    #celular {
      flex: 1; /* ocupa todo el espacio restante */
      padding: 10px 15px;
      border: 1px solid #17C6B8;
      border-radius: 12px;
    }
    button {
      grid-column: span 2;
      padding: 12px;
      border: none; border-radius: 15px;
      background: linear-gradient(-45deg, #ee7752, #e73c7e, #23a6d5, #23d5ab);
	    background-size: 400% 400%;
      color: white; 
	    animation: gradient 15s ease infinite; /* Animación color gradient */ 
      font-size: 16px; font-weight: bold;
      cursor: pointer; gap: 1rem;
      display: flex; justify-content: center; align-items: center;
      }
      @keyframes gradient {
        0% {
            background-position: 0% 50%;
        }
        50% {
            background-position: 100% 50%;
        }
        100% {
            background-position: 0% 50%;
        }
      }
      button:hover { background: #215F84; color: white;}
      .msg { margin-top: 15px; text-align: center; font-weight: bold; }
      .success { color: green; }
      .error { color: red; }
      a {
          text-description: none; 
          color: #215F84;
      }
      .status-msg {
        margin-top: 16px;
        padding: 12px 16px;
        border-radius: 12px;
        font-weight: 600;
        text-align: center;
        transition: all 0.3s ease;
      }
      /* Estados */
      .status-sending {
        background-color: #e0f7fa;
        color: #006064;
        border: 1px solid #00acc1;
      }
      .status-success {
        background-color: #e8f5e9;
        color: #2e7d32;
        border: 1px solid #43a047;
      }

      .status-error {
        background-color: #ffebee;
        color: #c62828;
        border: 1px solid #e53935;
      }
  </style>
  <!-- HTML -->
  <div class="form-box">
    <!-- Encabezado Logo/Título-->
    <div class="title">
        <div class="title-content">
            <h3 style="color: #ffffffff;">Aprobación de Desembolso</h3>
            <img src="https://www.tucreditodirecto.com/wp-content/uploads/2025/09/image-removebg-preview-1-2.png" alt="icono_Desembolso"  width="70px" height="auto">
        </div>
    </div>
    <!-- Formulario -->
    <form id="druoDisbursementForm">
      <!-- type -->
        <div>
          <label for="type">Tipo de Usuario*</label>
          <input type="text" id="type" placeholder="INDIVIDUAL" value="INDIVIDUAL" required readonly style=" width: 100%; padding: 10px; border: 1px solid #17C6B8; border-radius: 15px;">
        </div>
      <!-- email -->
        <div>
          <label for="email">Correo electrónico*</label>
          <input type="email" id="email" required style=" width: 100%; padding: 10px; border: 1px solid #17C6B8; border-radius: 15px;">
        </div>
      <!-- first_name -->
        <div>
          <label for="first_name">Nombres Completos*</label>
          <input type="text" id="first_name" required style=" width: 100%; padding: 10px; border: 1px solid #17C6B8; border-radius: 15px;">
        </div>
      <!-- last_name -->
        <div>
          <label for="last_name">Apellidos Completos*</label>
          <input type="text" id="last_name" required style=" width: 100%; padding: 10px; border: 1px solid #17C6B8; border-radius: 15px;">
        </div>
      <!-- local_id -->
        <div>
          <label for="local_id">Número de Documento*</label>
          <input type="text" id="local_id" required style=" width: 100%; padding: 10px; border: 1px solid #17C6B8; border-radius: 15px;">
        </div>
      <!-- local_id_type -->
        <div>
          <label for="local_id_type">Tipo documento*</label>
          <input type="text" id="local_id_type" placeholder="NATIONAL_IDENTITY_CARD" value="NATIONAL_IDENTITY_CARD" required  readonly style=" width: 100%; padding: 10px; border: 1px solid #17C6B8; border-radius: 15px;">
        </div>
      <!-- local_id_country -->
        <div>
          <label for="local_id_country" style="display: flex; display: flex; align-items: center; gap: 0.5rem;  ">
            <svg width="18" height="18" viewBox="0 0 18 18" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M16 2.5H2C1.46957 2.5 0.960859 2.71071 0.585786 3.08579C0.210714 3.46086 0 3.96957 0 4.5L0 9H18V4.5C18 3.96957 17.7893 3.46086 17.4142 3.08579C17.0391 2.71071 16.5304 2.5 16 2.5Z" fill="#FBD116"/>
              <path d="M0 9H18V12.5H0V9Z" fill="#22408C"/>
              <path d="M0 13.5C0 14.0304 0.210714 14.5391 0.585786 14.9142C0.960859 15.2893 1.46957 15.5 2 15.5H16C16.5304 15.5 17.0391 15.2893 17.4142 14.9142C17.7893 14.5391 18 14.0304 18 13.5V12.5H0V13.5Z" fill="#CE2028"/>
            </svg>
            País*
          </label>
          <input type="text" id="local_id_country" placeholder="COL" value="COL" readonly required style=" width: 100%; padding: 10px; border: 1px solid #17C6B8; border-radius: 15px;">
        </div>
      <!-- Pagar Cuota -->
        <button type="submit">
            ACEPTAR DESEMBOLSO
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M5.25 5C4.38805 5 3.5614 5.34241 2.9519 5.9519C2.34241 6.5614 2 7.38805 2 8.25V9.5H22V8.25C22 7.8232 21.9159 7.40059 21.7526 7.00628C21.5893 6.61197 21.3499 6.25369 21.0481 5.9519C20.7463 5.65011 20.388 5.41072 19.9937 5.24739C19.5994 5.08406 19.1768 5 18.75 5H5.25ZM22 11H2V15.75C2 16.612 2.34241 17.4386 2.9519 18.0481C3.5614 18.6576 4.38805 19 5.25 19H18.75C19.1768 19 19.5994 18.9159 19.9937 18.7526C20.388 18.5893 20.7463 18.3499 21.0481 18.0481C21.3499 17.7463 21.5893 17.388 21.7526 16.9937C21.9159 16.5994 22 16.1768 22 15.75V11ZM15.75 14.5H18.25C18.4489 14.5 18.6397 14.579 18.7803 14.7197C18.921 14.8603 19 15.0511 19 15.25C19 15.4489 18.921 15.6397 18.7803 15.7803C18.6397 15.921 18.4489 16 18.25 16H15.75C15.5511 16 15.3603 15.921 15.2197 15.7803C15.079 15.6397 15 15.4489 15 15.25C15 15.0511 15.079 14.8603 15.2197 14.7197C15.3603 14.579 15.5511 14.5 15.75 14.5Z" fill="#F5F5F5"/>
            </svg>
        </button>
        <input type="hidden" id="form_type" value="desembolso">
    </form>
    <div id="druoDisbursementResult" class="status-msg" style="margin-top:12px; white-space:pre-wrap;"></div>
  </div>
  <!-- Script -->
  <script>
    (function(){
      const form   = document.getElementById('druoDisbursementForm');
      const result = document.getElementById('druoDisbursementResult');

      // función para setear mensaje y clase
      function setStatus(message, type) {
        result.textContent = message;
        result.className   = 'status-msg status-' + type;
      }

      form.addEventListener('submit', async function(e){
        e.preventDefault();
        setStatus('Enviando datos...', 'sending');

        const userData = {
          type: document.getElementById('type').value,
          email: document.getElementById('email').value,
          first_name: document.getElementById('first_name').value,
          last_name: document.getElementById('last_name').value,
          local_id: document.getElementById('local_id').value,
          local_id_type: document.getElementById('local_id_type').value,
          local_id_country: document.getElementById('local_id_country').value,
          source_form: document.getElementById('form_type').value
        };

        try {
          const res = await fetch('<?php echo esc_url( home_url( '/wp-json/druo/v1/disbursement' ) ); ?>', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ user: userData })
          });

          const data = await res.json();

          if (res.ok && data.connect_link && data.connect_link.url) {
            setStatus('¡Solicitud exitosa! Redirigiendo...', 'success');
            setTimeout(() => window.location.href = data.connect_link.url, 1000);
          } else {
            console.error('Error en la respuesta:', data);
            setStatus('Ocurrió un error al procesar el desembolso. Intenta nuevamente.', 'error');
          }

        } catch (err) {
          console.error('Error en el fetch:', err);
          setStatus('Error de conexión. Intenta nuevamente más tarde.', 'error');
        }
      });
    })();
  </script>
  <?php
  return ob_get_clean();
}
