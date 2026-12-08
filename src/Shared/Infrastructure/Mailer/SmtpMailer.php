<?php

namespace App\Shared\Infrastructure\Mailer;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

use App\Shared\Application\Port\MailerInterface; 
use App\Shared\Application\DTO\MailDTO;


final class SmtpMailer implements MailerInterface {
    public function __construct(
        private readonly string $host,
        private readonly string $user,
        private readonly string $pass,
        private readonly int $port,
    ){}

    public function send(MailDTO $data):void {
        $mail = $this->message($data);

        try {
            foreach ($data->recipients() as $email) {
                $mail->addAddress($email);
                $mail->send();
                $mail->clearAddresses();
                error_log("[SmtpMailer]: Email enviado");
            }
        } catch (\Throwable $th) {
                error_log("[SmtpMailer]: Email no enviado".$th->getMessage());
                throw $th;
        }finally{
            $mail->smtpClose();
        }
    }

    /**
     * El mensaje listo para mandar, sin destinatarios: send() los va añadiendo de uno en uno y reutiliza la
     * conexión. Público para poder probar el mensaje sin red (con preSend()); no es parte del puerto.
     */
    public function message(MailDTO $data):PHPMailer {
        $appName="JKApp";
        $mail = new PHPMailer(true);
        // Los textos de la app van en UTF-8. Sin esto PHPMailer declara iso-8859-1 y las tildes se leen rotas.
        $mail->CharSet = PHPMailer::CHARSET_UTF8;

        //$mail->SMTPDebug = SMTP::DEBUG_SERVER; //Enable verbose debug output
        $mail->isSMTP(); //Send using SMTP
        $mail->Host       = $this->host; //Set the SMTP server to send through
        $mail->SMTPAuth   = true; //Enable SMTP authentication
        $mail->Username   = $this->user; //SMTP username
        $mail->Password   = $this->pass; //SMTP password
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS; //Enable implicit TLS encryption
        $mail->Port       = $this->port; //TCP port to connect to; use 587 if you have set `SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS
        $mail->SMTPKeepAlive = true; // agrégalo para mantener la conexión SMTP abierta después de cada email enviado
        $mail->isHTML(true); //Set email format to HTML
        $mail->Subject = $data->subject().' - '.$appName;

        $mail->setFrom($this->user, $appName); //Remitente
        //Content
        $mail->Body = $data->messageBody();
        $mail->AltBody = $data->altBody().' - '.$appName;

        return $mail;
    }
}
