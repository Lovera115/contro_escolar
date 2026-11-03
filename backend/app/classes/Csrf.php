<?php 

class Csrf
{

  private $length = 32;
  private $token;

  // Crear nuestro token si no existe y es el primer ingreso al sitio
  public function __construct()
  {
    if(!isset($_SESSION['csrf_token'])) {
      $this->generate();
      $_SESSION['csrf_token'] =
      [
        'token' => $this->token
      ];

      return $this;
    }

    $this->token            = $_SESSION['csrf_token']['token'];

    return $this;
  }

  /**
   * Método para generar un nuevo token
   *
   * @return void
   */
  private function generate()
  {
    if (function_exists('random_bytes')) {
      $this->token = bin2hex(random_bytes($this->length));
    } elseif (function_exists('openssl_random_pseudo_bytes')) {
      $strong = false;
      $bytes = openssl_random_pseudo_bytes($this->length, $strong);
      if ($bytes === false || !$strong) {
        throw new RuntimeException('No se pudo generar un token CSRF criptográficamente seguro.');
      }
      $this->token = bin2hex($bytes);
    } else {
      throw new RuntimeException('No hay un generador criptográfico disponible para el token CSRF.');
    }

    return $this->token;
  }

  /**
   * Validar el token de la petición con el del sistema
   *
   * @param string $csrf_token
   * @param boolean $validate_expiration
   * @return void
   */
  public static function validate($csrf_token, $validate_expiration = false)
  {
    $self = new self();

    if(!hash_equals($self->get_token(), $csrf_token)) {
      return false;
    }

    return true;
  }

  /**
   * Método para obtener el token
   *
   * @return string
   */
  public function get_token()
  {
    return $this->token;
  }
}