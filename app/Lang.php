<?php
// What buyers read (order forms, thank-you pages, emails) in the store's language.
// A missing phrase falls back to English. Add a language: copy one block, translate the right side.

declare(strict_types=1);

namespace Venturi;

final class Lang
{
    public const NAMES = ['en' => 'English', 'ms' => 'Bahasa Melayu', 'id' => 'Bahasa Indonesia', 'es' => 'Español', 'pt' => 'Português', 'fr' => 'Français', 'de' => 'Deutsch'];

    /**
     * $ctx may be a page context (with 'store'), a store row, or a language code. A store's own
     * words (Settings > Wording) win over the translation.
     */
    public static function t(string $text, array|string|null $ctx = null): string
    {
        if (is_array($ctx)) {
            $store = isset($ctx['store']) && is_array($ctx['store']) ? $ctx['store'] : (isset($ctx['currency']) ? $ctx : null);
            $own = trim((string) (Words::overrides($store)[$text] ?? ''));
            if ($own !== '') {
                return $own;
            }
        }
        $lang = is_string($ctx) ? $ctx : (string) ($ctx['store']['locale'] ?? $ctx['locale'] ?? 'en');
        return self::WORDS[$lang][$text] ?? $text;
    }

    /** Every phrase buyers can see, with the part of the page it belongs to: [[phrase, group], ...]. */
    public static function phrases(): array
    {
        $out = [];
        foreach (self::GROUPS as $group => $list) {
            foreach ($list as $p) {
                $out[] = [$p, $group];
            }
        }
        return $out;
    }

    private const GROUPS = [
        'Order form' => ['Choose your option', 'Your details', 'Full name', 'Phone', 'Email', 'optional', 'Delivery address', 'Address',
            'Apartment, unit, floor', 'Postcode', 'City', 'State / region', 'Country', 'Yes, add %s for %s', 'Have a discount code?', 'Discount code',
            'Apply', 'Payment', 'Subtotal', 'Delivery', 'Discount', 'Total', 'Complete my order', 'Secure checkout. Your details are encrypted.',
            'Payments are not available right now.'],
        'Messages on the order form' => ['Please check the highlighted fields.', 'Enter your name.', 'Enter a valid email.', 'Enter your phone number.',
            'Enter your delivery address.', 'Pick a way to pay.', 'That code isn\'t valid.', 'This product is no longer available.', 'Sorry, this is sold out.',
            'Could not start the payment. Try again or pick another way to pay.', 'The payment didn\'t go through. Try again or pick another way to pay.',
            'That code needs an order of at least %s.', 'Too many tries. Wait a minute, then try again.'],
        'Upsells and lead forms' => ['Yes, add it to my order', 'No thanks', 'Name', 'Send it to me'],
        'Thank-you page' => ['Order', 'Paid', 'Awaiting payment', 'Processing', 'How to pay', 'Your downloads', 'Download',
            'We couldn\'t find your order on this device, but it went through: check your email for the details.'],
        'Countdown' => ['hours', 'min', 'sec'],
        'Other pages' => ['This page is taking a short break', 'Please come back a little later.', 'Page not found', 'This page doesn\'t exist, or it moved.',
            'This link has expired.', 'Continue'],
        'Page footer' => ['Terms', 'Privacy', 'Refunds', 'Contact'],
    ];

    private const WORDS = [
        'ms' => [
            'Your order #{order} from {store}' => 'Pesanan anda #{order} daripada {store}', 'Thank you, {name}' => 'Terima kasih, {name}', 'We have your order. Here are the details.' => 'Pesanan anda telah kami terima. Ini butirannya.', 'Your order is placed. Here is how to pay for it.' => 'Pesanan anda telah dibuat. Ini cara untuk membayarnya.', 'Questions? Reply to this email and we will help.' => 'Ada soalan? Balas e-mel ini dan kami akan membantu.', 'Here it is, {name}' => 'Ini dia, {name}', 'Your bank is taking longer than usual. We will email you as soon as the payment is confirmed.' => 'Bank anda mengambil masa lebih lama daripada biasa. Kami akan menghantar e-mel sebaik sahaja pembayaran disahkan.',
            'This page is taking a short break' => 'Halaman ini berehat sebentar', 'Please come back a little later.' => 'Sila kembali sebentar lagi.', 'Page not found' => 'Halaman tidak dijumpai', 'This page doesn\'t exist, or it moved.' => 'Halaman ini tiada, atau telah dipindahkan.',
            'Name' => 'Nama', 'Email' => 'E-mel', 'Phone' => 'Telefon', 'optional' => 'pilihan', 'Send it to me' => 'Hantar kepada saya',
            'Yes, add it to my order' => 'Ya, tambah ke pesanan saya', 'No thanks' => 'Tidak, terima kasih', 'Choose your option' => 'Pilih pakej anda',
            'Your details' => 'Maklumat anda', 'Full name' => 'Nama penuh', 'Delivery address' => 'Alamat penghantaran', 'Address' => 'Alamat',
            'Apartment, unit, floor' => 'No. unit, tingkat', 'Postcode' => 'Poskod', 'City' => 'Bandar', 'State / region' => 'Negeri', 'Country' => 'Negara',
            'Yes, add %s for %s' => 'Ya, tambah %s dengan harga %s', 'Have a discount code?' => 'Ada kod diskaun?', 'Discount code' => 'Kod diskaun', 'Apply' => 'Guna',
            'Payment' => 'Pembayaran', 'Payments are not available right now.' => 'Pembayaran tidak tersedia buat masa ini.', 'Subtotal' => 'Jumlah kecil',
            'Delivery' => 'Penghantaran', 'Discount' => 'Diskaun', 'Total' => 'Jumlah', 'Complete my order' => 'Sahkan pesanan saya',
            'Secure checkout. Your details are encrypted.' => 'Pembayaran selamat. Maklumat anda disulitkan.',
            'We couldn\'t find your order on this device, but it went through: check your email for the details.' => 'Pesanan anda tidak dapat dipaparkan di peranti ini, tetapi ia telah diterima: semak e-mel anda untuk butirannya.',
            'Paid' => 'Telah dibayar', 'Awaiting payment' => 'Menunggu bayaran', 'Processing' => 'Sedang diproses', 'Order' => 'Pesanan', 'How to pay' => 'Cara membayar',
            'Your downloads' => 'Muat turun anda', 'hours' => 'jam', 'min' => 'minit', 'sec' => 'saat',
            'This product is no longer available.' => 'Produk ini sudah tiada.', 'Sorry, this is sold out.' => 'Maaf, stok telah habis.',
            'That code isn\'t valid.' => 'Kod itu tidak sah.', 'Please check the highlighted fields.' => 'Sila semak ruangan yang ditanda.',
            'Enter your name.' => 'Masukkan nama anda.', 'Enter a valid email.' => 'Masukkan e-mel yang sah.', 'Enter your phone number.' => 'Masukkan nombor telefon anda.',
            'Enter your delivery address.' => 'Masukkan alamat penghantaran anda.', 'Pick a way to pay.' => 'Pilih cara pembayaran.',
            'Could not start the payment. Try again or pick another way to pay.' => 'Pembayaran tidak dapat dimulakan. Cuba lagi atau pilih cara pembayaran lain.',
            'The payment didn\'t go through. Try again or pick another way to pay.' => 'Pembayaran tidak berjaya. Cuba lagi atau pilih cara pembayaran lain.',
            'Confirming your payment' => 'Mengesahkan pembayaran anda', 'This takes a few seconds. Please keep this page open.' => 'Ini mengambil masa beberapa saat. Sila jangan tutup halaman ini.',
            'Download' => 'Muat turun',
            'This link has expired.' => 'Pautan ini telah tamat tempoh.',
            'Continue' => 'Teruskan',
            'Terms' => 'Terma', 'Privacy' => 'Privasi', 'Refunds' => 'Bayaran balik', 'Contact' => 'Hubungi',
            'That code needs an order of at least %s.' => 'Kod itu memerlukan pesanan sekurang-kurangnya %s.',
            'Too many tries. Wait a minute, then try again.' => 'Terlalu banyak cubaan. Tunggu seminit, kemudian cuba lagi.',
            'Hi {name}, this is {store} about your order #{order} ({total}).' => 'Hai {name}, ini {store} berkenaan pesanan anda #{order} ({total}).',
            'Hi {name}, this is {store}.' => 'Hai {name}, ini {store}.',
            'Hi {name}, this is {store}. Your order #{order} ({total}) didn\'t go through. Can we help you finish it?' => 'Hai {name}, ini {store}. Pesanan anda #{order} ({total}) tidak berjaya. Boleh kami bantu anda selesaikannya?',
        ],
        'id' => [
            'Your order #{order} from {store}' => 'Pesanan Anda #{order} dari {store}', 'Thank you, {name}' => 'Terima kasih, {name}', 'We have your order. Here are the details.' => 'Pesanan Anda sudah kami terima. Berikut rinciannya.', 'Your order is placed. Here is how to pay for it.' => 'Pesanan Anda sudah dibuat. Berikut cara membayarnya.', 'Questions? Reply to this email and we will help.' => 'Ada pertanyaan? Balas email ini, kami siap membantu.', 'This takes a few seconds. Please keep this page open.' => 'Ini hanya beberapa detik. Jangan tutup halaman ini.',
            'This page is taking a short break' => 'Halaman ini sedang rehat sebentar', 'Please come back a little later.' => 'Silakan kembali beberapa saat lagi.', 'Page not found' => 'Halaman tidak ditemukan', 'This page doesn\'t exist, or it moved.' => 'Halaman ini tidak ada, atau sudah dipindahkan.',
            'Name' => 'Nama', 'Email' => 'Email', 'Phone' => 'Telepon', 'optional' => 'opsional', 'Send it to me' => 'Kirim ke saya',
            'Yes, add it to my order' => 'Ya, tambahkan ke pesanan saya', 'No thanks' => 'Tidak, terima kasih', 'Choose your option' => 'Pilih paket Anda',
            'Your details' => 'Data Anda', 'Full name' => 'Nama lengkap', 'Delivery address' => 'Alamat pengiriman', 'Address' => 'Alamat',
            'Apartment, unit, floor' => 'Unit, lantai', 'Postcode' => 'Kode pos', 'City' => 'Kota', 'State / region' => 'Provinsi', 'Country' => 'Negara',
            'Yes, add %s for %s' => 'Ya, tambahkan %s seharga %s', 'Have a discount code?' => 'Punya kode diskon?', 'Discount code' => 'Kode diskon', 'Apply' => 'Pakai',
            'Payment' => 'Pembayaran', 'Payments are not available right now.' => 'Pembayaran sedang tidak tersedia.', 'Subtotal' => 'Subtotal',
            'Delivery' => 'Ongkir', 'Discount' => 'Diskon', 'Total' => 'Total', 'Complete my order' => 'Selesaikan pesanan',
            'Secure checkout. Your details are encrypted.' => 'Checkout aman. Data Anda dienkripsi.', 'Paid' => 'Lunas', 'Awaiting payment' => 'Menunggu pembayaran',
            'Processing' => 'Diproses', 'Order' => 'Pesanan', 'How to pay' => 'Cara membayar', 'Your downloads' => 'Unduhan Anda', 'hours' => 'jam', 'min' => 'menit', 'sec' => 'detik',
            'Please check the highlighted fields.' => 'Periksa kolom yang ditandai.', 'Pick a way to pay.' => 'Pilih cara bayar.',
            'Confirming your payment' => 'Mengonfirmasi pembayaran Anda',
            'Download' => 'Unduh',
            'Enter your name.' => 'Masukkan nama Anda.', 'Enter a valid email.' => 'Masukkan email yang valid.',
            'Enter your phone number.' => 'Masukkan nomor telepon Anda.', 'Enter your delivery address.' => 'Masukkan alamat pengiriman Anda.',
            'That code isn\'t valid.' => 'Kode itu tidak berlaku.', 'This product is no longer available.' => 'Produk ini sudah tidak tersedia.',
            'Sorry, this is sold out.' => 'Maaf, stoknya habis.',
            'Could not start the payment. Try again or pick another way to pay.' => 'Pembayaran tidak bisa dimulai. Coba lagi atau pilih cara bayar lain.',
            'The payment didn\'t go through. Try again or pick another way to pay.' => 'Pembayaran tidak berhasil. Coba lagi atau pilih cara bayar lain.',
            'We couldn\'t find your order on this device, but it went through: check your email for the details.' => 'Pesanan Anda tidak ditemukan di perangkat ini, tetapi sudah masuk: cek email Anda untuk detailnya.',
            'This link has expired.' => 'Tautan ini sudah kedaluwarsa.', 'Continue' => 'Lanjutkan', 'Terms' => 'Ketentuan', 'Privacy' => 'Privasi',
            'Refunds' => 'Pengembalian dana', 'Contact' => 'Kontak',
            'That code needs an order of at least %s.' => 'Kode itu butuh pesanan minimal %s.',
            'Too many tries. Wait a minute, then try again.' => 'Terlalu banyak percobaan. Tunggu sebentar, lalu coba lagi.',
            'Here it is, {name}' => 'Ini dia, {name}',
            'Your bank is taking longer than usual. We will email you as soon as the payment is confirmed.' => 'Bank Anda butuh waktu lebih lama dari biasanya. Kami akan mengirim email begitu pembayaran dikonfirmasi.',
            'Hi {name}, this is {store} about your order #{order} ({total}).' => 'Halo {name}, ini {store} soal pesanan Anda #{order} ({total}).',
            'Hi {name}, this is {store}.' => 'Halo {name}, ini {store}.',
            'Hi {name}, this is {store}. Your order #{order} ({total}) didn\'t go through. Can we help you finish it?' => 'Halo {name}, ini {store}. Pesanan Anda #{order} ({total}) belum berhasil. Boleh kami bantu menyelesaikannya?',
        ],
        'es' => [
            'Your order #{order} from {store}' => 'Tu pedido #{order} de {store}', 'Thank you, {name}' => 'Gracias, {name}', 'We have your order. Here are the details.' => 'Hemos recibido tu pedido. Estos son los detalles.', 'Your order is placed. Here is how to pay for it.' => 'Tu pedido está hecho. Así puedes pagarlo.', 'Questions? Reply to this email and we will help.' => '¿Preguntas? Responde a este correo y te ayudamos.', 'This takes a few seconds. Please keep this page open.' => 'Tarda unos segundos. No cierres esta página.',
            'This page is taking a short break' => 'Esta página está en pausa', 'Please come back a little later.' => 'Vuelve un poco más tarde.', 'Page not found' => 'Página no encontrada', 'This page doesn\'t exist, or it moved.' => 'Esta página no existe o se ha movido.',
            'Name' => 'Nombre', 'Email' => 'Correo electrónico', 'Phone' => 'Teléfono', 'optional' => 'opcional', 'Send it to me' => 'Envíamelo',
            'Yes, add it to my order' => 'Sí, añadir a mi pedido', 'No thanks' => 'No, gracias', 'Choose your option' => 'Elige tu opción',
            'Your details' => 'Tus datos', 'Full name' => 'Nombre completo', 'Delivery address' => 'Dirección de entrega', 'Address' => 'Dirección',
            'Apartment, unit, floor' => 'Piso, puerta', 'Postcode' => 'Código postal', 'City' => 'Ciudad', 'State / region' => 'Provincia / región', 'Country' => 'País',
            'Yes, add %s for %s' => 'Sí, añadir %s por %s', 'Have a discount code?' => '¿Tienes un código de descuento?', 'Discount code' => 'Código de descuento', 'Apply' => 'Aplicar',
            'Payment' => 'Pago', 'Subtotal' => 'Subtotal', 'Delivery' => 'Envío', 'Discount' => 'Descuento', 'Total' => 'Total', 'Complete my order' => 'Completar mi pedido',
            'Secure checkout. Your details are encrypted.' => 'Pago seguro. Tus datos están cifrados.', 'Paid' => 'Pagado', 'Awaiting payment' => 'Pendiente de pago',
            'Processing' => 'En proceso', 'Order' => 'Pedido', 'How to pay' => 'Cómo pagar', 'Your downloads' => 'Tus descargas', 'hours' => 'horas', 'min' => 'min', 'sec' => 'seg',
            'Please check the highlighted fields.' => 'Revisa los campos marcados.', 'Pick a way to pay.' => 'Elige cómo pagar.', 'Confirming your payment' => 'Confirmando tu pago',
            'Download' => 'Descargar',
            'Payments are not available right now.' => 'Los pagos no están disponibles en este momento.', 'Enter your name.' => 'Escribe tu nombre.',
            'Enter a valid email.' => 'Escribe un correo electrónico válido.', 'Enter your phone number.' => 'Escribe tu número de teléfono.',
            'Enter your delivery address.' => 'Escribe tu dirección de entrega.', 'That code isn\'t valid.' => 'Ese código no es válido.',
            'This product is no longer available.' => 'Este producto ya no está disponible.',
            'Sorry, this is sold out.' => 'Lo sentimos, está agotado.',
            'Could not start the payment. Try again or pick another way to pay.' => 'No se pudo iniciar el pago. Inténtalo de nuevo o elige otra forma de pago.',
            'The payment didn\'t go through. Try again or pick another way to pay.' => 'El pago no se completó. Inténtalo de nuevo o elige otra forma de pago.',
            'We couldn\'t find your order on this device, but it went through: check your email for the details.' => 'No encontramos tu pedido en este dispositivo, pero se realizó: revisa tu correo para ver los detalles.',
            'This link has expired.' => 'Este enlace ha caducado.', 'Continue' => 'Continuar', 'Terms' => 'Términos', 'Privacy' => 'Privacidad',
            'Refunds' => 'Reembolsos', 'Contact' => 'Contacto',
            'That code needs an order of at least %s.' => 'Ese código necesita un pedido de al menos %s.',
            'Too many tries. Wait a minute, then try again.' => 'Demasiados intentos. Espera un minuto y vuelve a intentarlo.',
            'Here it is, {name}' => 'Aquí lo tienes, {name}',
            'Your bank is taking longer than usual. We will email you as soon as the payment is confirmed.' => 'Tu banco está tardando más de lo normal. Te enviaremos un correo en cuanto se confirme el pago.',
            'Hi {name}, this is {store} about your order #{order} ({total}).' => 'Hola {name}, te escribimos de {store} sobre tu pedido #{order} ({total}).',
            'Hi {name}, this is {store}.' => 'Hola {name}, te escribimos de {store}.',
            'Hi {name}, this is {store}. Your order #{order} ({total}) didn\'t go through. Can we help you finish it?' => 'Hola {name}, te escribimos de {store}. Tu pedido #{order} ({total}) no se completó. ¿Te ayudamos a terminarlo?',
        ],
        'pt' => [
            'Your order #{order} from {store}' => 'Seu pedido #{order} de {store}', 'Thank you, {name}' => 'Obrigado, {name}', 'We have your order. Here are the details.' => 'Recebemos seu pedido. Veja os detalhes.', 'Your order is placed. Here is how to pay for it.' => 'Seu pedido foi feito. Veja como pagar.', 'Questions? Reply to this email and we will help.' => 'Dúvidas? Responda este e-mail e nós ajudamos.', 'This takes a few seconds. Please keep this page open.' => 'Leva alguns segundos. Mantenha esta página aberta.',
            'This page is taking a short break' => 'Esta página está em pausa', 'Please come back a little later.' => 'Volte um pouco mais tarde.', 'Page not found' => 'Página não encontrada', 'This page doesn\'t exist, or it moved.' => 'Esta página não existe ou foi movida.',
            'Name' => 'Nome', 'Email' => 'E-mail', 'Phone' => 'Telefone', 'optional' => 'opcional', 'Send it to me' => 'Quero receber',
            'Yes, add it to my order' => 'Sim, adicionar ao meu pedido', 'No thanks' => 'Não, obrigado', 'Choose your option' => 'Escolha sua opção',
            'Your details' => 'Seus dados', 'Full name' => 'Nome completo', 'Delivery address' => 'Endereço de entrega', 'Address' => 'Endereço',
            'Apartment, unit, floor' => 'Complemento', 'Postcode' => 'CEP', 'City' => 'Cidade', 'State / region' => 'Estado', 'Country' => 'País',
            'Yes, add %s for %s' => 'Sim, adicionar %s por %s', 'Have a discount code?' => 'Tem um cupom?', 'Discount code' => 'Cupom', 'Apply' => 'Aplicar',
            'Payment' => 'Pagamento', 'Subtotal' => 'Subtotal', 'Delivery' => 'Frete', 'Discount' => 'Desconto', 'Total' => 'Total', 'Complete my order' => 'Finalizar pedido',
            'Secure checkout. Your details are encrypted.' => 'Pagamento seguro. Seus dados são criptografados.', 'Paid' => 'Pago', 'Awaiting payment' => 'Aguardando pagamento',
            'Processing' => 'Processando', 'Order' => 'Pedido', 'How to pay' => 'Como pagar', 'Your downloads' => 'Seus downloads', 'hours' => 'horas', 'min' => 'min', 'sec' => 'seg',
            'Please check the highlighted fields.' => 'Confira os campos destacados.', 'Pick a way to pay.' => 'Escolha como pagar.', 'Confirming your payment' => 'Confirmando seu pagamento',
            'Download' => 'Baixar',
            'Payments are not available right now.' => 'Os pagamentos não estão disponíveis no momento.', 'Enter your name.' => 'Digite seu nome.',
            'Enter a valid email.' => 'Digite um e-mail válido.', 'Enter your phone number.' => 'Digite seu número de telefone.',
            'Enter your delivery address.' => 'Digite seu endereço de entrega.', 'That code isn\'t valid.' => 'Esse código não é válido.',
            'This product is no longer available.' => 'Este produto não está mais disponível.', 'Sorry, this is sold out.' => 'Desculpe, esgotou.',
            'Could not start the payment. Try again or pick another way to pay.' => 'Não foi possível iniciar o pagamento. Tente de novo ou escolha outra forma de pagamento.',
            'The payment didn\'t go through. Try again or pick another way to pay.' => 'O pagamento não foi concluído. Tente de novo ou escolha outra forma de pagamento.',
            'We couldn\'t find your order on this device, but it went through: check your email for the details.' => 'Não encontramos seu pedido neste aparelho, mas ele foi feito: confira seu e-mail para ver os detalhes.',
            'This link has expired.' => 'Este link expirou.', 'Continue' => 'Continuar', 'Terms' => 'Termos', 'Privacy' => 'Privacidade',
            'Refunds' => 'Reembolsos', 'Contact' => 'Contato',
            'That code needs an order of at least %s.' => 'Esse código exige um pedido de pelo menos %s.',
            'Too many tries. Wait a minute, then try again.' => 'Muitas tentativas. Espere um minuto e tente de novo.',
            'Here it is, {name}' => 'Aqui está, {name}',
            'Your bank is taking longer than usual. We will email you as soon as the payment is confirmed.' => 'Seu banco está demorando mais que o normal. Enviaremos um e-mail assim que o pagamento for confirmado.',
            'Hi {name}, this is {store} about your order #{order} ({total}).' => 'Olá {name}, aqui é a {store}, sobre o seu pedido #{order} ({total}).',
            'Hi {name}, this is {store}.' => 'Olá {name}, aqui é a {store}.',
            'Hi {name}, this is {store}. Your order #{order} ({total}) didn\'t go through. Can we help you finish it?' => 'Olá {name}, aqui é a {store}. Seu pedido #{order} ({total}) não foi concluído. Podemos ajudar você a finalizar?',
        ],
        'fr' => [
            'Your order #{order} from {store}' => 'Votre commande n° {order} chez {store}', 'Thank you, {name}' => 'Merci, {name}', 'We have your order. Here are the details.' => 'Nous avons bien reçu votre commande. Voici le détail.', 'Your order is placed. Here is how to pay for it.' => 'Votre commande est passée. Voici comment la régler.', 'Questions? Reply to this email and we will help.' => 'Une question ? Répondez à cet e-mail, nous vous aiderons.', 'This takes a few seconds. Please keep this page open.' => 'Cela prend quelques secondes. Gardez cette page ouverte.',
            'This page is taking a short break' => 'Cette page fait une petite pause', 'Please come back a little later.' => 'Revenez un peu plus tard.', 'Page not found' => 'Page introuvable', 'This page doesn\'t exist, or it moved.' => 'Cette page n\'existe pas ou a été déplacée.',
            'Name' => 'Nom', 'Email' => 'E-mail', 'Phone' => 'Téléphone', 'optional' => 'facultatif', 'Send it to me' => 'Je le veux',
            'Yes, add it to my order' => 'Oui, l\'ajouter à ma commande', 'No thanks' => 'Non merci', 'Choose your option' => 'Choisissez votre option',
            'Your details' => 'Vos coordonnées', 'Full name' => 'Nom complet', 'Delivery address' => 'Adresse de livraison', 'Address' => 'Adresse',
            'Apartment, unit, floor' => 'Appartement, étage', 'Postcode' => 'Code postal', 'City' => 'Ville', 'State / region' => 'Région', 'Country' => 'Pays',
            'Yes, add %s for %s' => 'Oui, ajouter %s pour %s', 'Have a discount code?' => 'Un code promo ?', 'Discount code' => 'Code promo', 'Apply' => 'Appliquer',
            'Payment' => 'Paiement', 'Subtotal' => 'Sous-total', 'Delivery' => 'Livraison', 'Discount' => 'Remise', 'Total' => 'Total', 'Complete my order' => 'Valider ma commande',
            'Secure checkout. Your details are encrypted.' => 'Paiement sécurisé. Vos données sont chiffrées.', 'Paid' => 'Payée', 'Awaiting payment' => 'En attente de paiement',
            'Processing' => 'En cours', 'Order' => 'Commande', 'How to pay' => 'Comment payer', 'Your downloads' => 'Vos téléchargements', 'hours' => 'h', 'min' => 'min', 'sec' => 's',
            'Please check the highlighted fields.' => 'Vérifiez les champs signalés.', 'Pick a way to pay.' => 'Choisissez un moyen de paiement.', 'Confirming your payment' => 'Confirmation de votre paiement',
            'Download' => 'Télécharger',
            'Payments are not available right now.' => 'Les paiements ne sont pas disponibles pour le moment.',
            'Enter your name.' => 'Saisissez votre nom.', 'Enter a valid email.' => 'Saisissez une adresse e-mail valide.',
            'Enter your phone number.' => 'Saisissez votre numéro de téléphone.',
            'Enter your delivery address.' => 'Saisissez votre adresse de livraison.', 'That code isn\'t valid.' => 'Ce code n\'est pas valide.',
            'This product is no longer available.' => 'Ce produit n\'est plus disponible.',
            'Sorry, this is sold out.' => 'Désolé, ce produit est épuisé.',
            'Could not start the payment. Try again or pick another way to pay.' => 'Le paiement n\'a pas pu démarrer. Réessayez ou choisissez un autre moyen de paiement.',
            'The payment didn\'t go through. Try again or pick another way to pay.' => 'Le paiement n\'a pas abouti. Réessayez ou choisissez un autre moyen de paiement.',
            'We couldn\'t find your order on this device, but it went through: check your email for the details.' => 'Nous ne trouvons pas votre commande sur cet appareil, mais elle a bien été passée : consultez votre e-mail pour les détails.',
            'This link has expired.' => 'Ce lien a expiré.', 'Continue' => 'Continuer', 'Terms' => 'Conditions', 'Privacy' => 'Confidentialité',
            'Refunds' => 'Remboursements', 'Contact' => 'Contact',
            'That code needs an order of at least %s.' => 'Ce code nécessite une commande d\'au moins %s.',
            'Too many tries. Wait a minute, then try again.' => 'Trop de tentatives. Attendez une minute, puis réessayez.',
            'Here it is, {name}' => 'Le voici, {name}',
            'Your bank is taking longer than usual. We will email you as soon as the payment is confirmed.' => 'Votre banque met plus de temps que d\'habitude. Nous vous enverrons un e-mail dès que le paiement sera confirmé.',
            'Hi {name}, this is {store} about your order #{order} ({total}).' => 'Bonjour {name}, ici {store} au sujet de votre commande n° {order} ({total}).',
            'Hi {name}, this is {store}.' => 'Bonjour {name}, ici {store}.',
            'Hi {name}, this is {store}. Your order #{order} ({total}) didn\'t go through. Can we help you finish it?' => 'Bonjour {name}, ici {store}. Votre commande n° {order} ({total}) n\'est pas passée. Pouvons-nous vous aider à la finaliser ?',
        ],
        'de' => [
            'Your order #{order} from {store}' => 'Deine Bestellung #{order} bei {store}', 'Thank you, {name}' => 'Danke, {name}', 'We have your order. Here are the details.' => 'Wir haben deine Bestellung erhalten. Hier sind die Details.', 'Your order is placed. Here is how to pay for it.' => 'Deine Bestellung ist aufgegeben. So bezahlst du sie.', 'Questions? Reply to this email and we will help.' => 'Fragen? Antworte einfach auf diese E-Mail.', 'This takes a few seconds. Please keep this page open.' => 'Das dauert ein paar Sekunden. Bitte lass diese Seite offen.',
            'This page is taking a short break' => 'Diese Seite macht gerade eine kurze Pause', 'Please come back a little later.' => 'Schau bitte etwas später wieder vorbei.', 'Page not found' => 'Seite nicht gefunden', 'This page doesn\'t exist, or it moved.' => 'Diese Seite gibt es nicht, oder sie wurde verschoben.',
            'Name' => 'Name', 'Email' => 'E-Mail', 'Phone' => 'Telefon', 'optional' => 'optional', 'Send it to me' => 'Jetzt anfordern',
            'Yes, add it to my order' => 'Ja, zur Bestellung hinzufügen', 'No thanks' => 'Nein danke', 'Choose your option' => 'Wähle deine Option',
            'Your details' => 'Deine Angaben', 'Full name' => 'Vor- und Nachname', 'Delivery address' => 'Lieferadresse', 'Address' => 'Straße und Hausnummer',
            'Apartment, unit, floor' => 'Adresszusatz', 'Postcode' => 'PLZ', 'City' => 'Ort', 'State / region' => 'Bundesland', 'Country' => 'Land',
            'Yes, add %s for %s' => 'Ja, %s für %s hinzufügen', 'Have a discount code?' => 'Gutscheincode?', 'Discount code' => 'Gutscheincode', 'Apply' => 'Einlösen',
            'Payment' => 'Zahlung', 'Subtotal' => 'Zwischensumme', 'Delivery' => 'Versand', 'Discount' => 'Rabatt', 'Total' => 'Gesamt', 'Complete my order' => 'Zahlungspflichtig bestellen',
            'Secure checkout. Your details are encrypted.' => 'Sichere Zahlung. Deine Daten werden verschlüsselt.', 'Paid' => 'Bezahlt', 'Awaiting payment' => 'Zahlung ausstehend',
            'Processing' => 'In Bearbeitung', 'Order' => 'Bestellung', 'How to pay' => 'So bezahlst du', 'Your downloads' => 'Deine Downloads', 'hours' => 'Std', 'min' => 'Min', 'sec' => 'Sek',
            'Please check the highlighted fields.' => 'Bitte prüfe die markierten Felder.', 'Pick a way to pay.' => 'Wähle eine Zahlungsart.', 'Confirming your payment' => 'Zahlung wird bestätigt',
            'Download' => 'Herunterladen',
            'Payments are not available right now.' => 'Zahlungen sind gerade nicht möglich.', 'Enter your name.' => 'Gib deinen Namen ein.',
            'Enter a valid email.' => 'Gib eine gültige E-Mail-Adresse ein.', 'Enter your phone number.' => 'Gib deine Telefonnummer ein.',
            'Enter your delivery address.' => 'Gib deine Lieferadresse ein.', 'That code isn\'t valid.' => 'Dieser Code ist nicht gültig.',
            'This product is no longer available.' => 'Dieses Produkt ist nicht mehr erhältlich.',
            'Sorry, this is sold out.' => 'Leider ausverkauft.',
            'Could not start the payment. Try again or pick another way to pay.' => 'Die Zahlung konnte nicht gestartet werden. Versuch es noch einmal oder wähle eine andere Zahlungsart.',
            'The payment didn\'t go through. Try again or pick another way to pay.' => 'Die Zahlung hat nicht geklappt. Versuch es noch einmal oder wähle eine andere Zahlungsart.',
            'We couldn\'t find your order on this device, but it went through: check your email for the details.' => 'Deine Bestellung ist auf diesem Gerät nicht zu finden, aber sie ist eingegangen: Die Details stehen in deiner E-Mail.',
            'This link has expired.' => 'Dieser Link ist abgelaufen.', 'Continue' => 'Weiter', 'Terms' => 'AGB', 'Privacy' => 'Datenschutz',
            'Refunds' => 'Rückerstattung', 'Contact' => 'Kontakt',
            'That code needs an order of at least %s.' => 'Dieser Code gilt ab einem Bestellwert von %s.',
            'Too many tries. Wait a minute, then try again.' => 'Zu viele Versuche. Warte eine Minute und versuch es dann noch einmal.',
            'Here it is, {name}' => 'Hier ist es, {name}',
            'Your bank is taking longer than usual. We will email you as soon as the payment is confirmed.' => 'Deine Bank braucht länger als sonst. Wir schicken dir eine E-Mail, sobald die Zahlung bestätigt ist.',
            'Hi {name}, this is {store} about your order #{order} ({total}).' => 'Hallo {name}, hier ist {store} wegen deiner Bestellung #{order} ({total}).',
            'Hi {name}, this is {store}.' => 'Hallo {name}, hier ist {store}.',
            'Hi {name}, this is {store}. Your order #{order} ({total}) didn\'t go through. Can we help you finish it?' => 'Hallo {name}, hier ist {store}. Deine Bestellung #{order} ({total}) ist nicht durchgegangen. Können wir dir helfen, sie abzuschließen?',
        ],
    ];
}
