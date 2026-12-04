{{-- Email de boas-vindas. HTML de email: tabelas e estilos inline (Gmail, Outlook e telemóvel). --}}
<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title>Bem-vindo(a) ao SGO - Grupo FEM</title>
</head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:Segoe UI,Helvetica,Arial,sans-serif;color:#0f172a;">
<div style="display:none;max-height:0;overflow:hidden;">A sua conta no SGO está pronta. Crie a sua palavra-passe e instale a app.</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;">
<tr><td align="center" style="padding:28px 12px;">
<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:18px;overflow:hidden;box-shadow:0 10px 30px rgba(15,23,42,.08);">

    {{-- Cabeçalho --}}
    <tr><td style="background:#0f172a;padding:28px 32px;" align="left">
        <table role="presentation" cellpadding="0" cellspacing="0"><tr>
            <td style="padding-right:14px;"><img src="{{ $message->embed(public_path('apple-touch-icon.png')) }}" width="48" height="48" alt="FEM" style="display:block;border-radius:12px;"></td>
            <td>
                <div style="color:#ffffff;font-size:18px;font-weight:700;letter-spacing:-.2px;">SGO - Grupo FEM</div>
                <div style="color:#94a3b8;font-size:13px;margin-top:2px;">Sistema de Gestão de Operações</div>
            </td>
        </tr></table>
    </td></tr>

    {{-- Saudação --}}
    <tr><td style="padding:32px 32px 8px;">
        <h1 style="margin:0 0 10px;font-size:24px;line-height:1.25;color:#0f172a;">Olá, {{ $nome }} 👋</h1>
        <p style="margin:0;font-size:15px;line-height:1.6;color:#475569;">
            Foi criada uma conta para si no SGO{{ $quemCriou ? ' por '.$quemCriou : '' }}.
            Só falta criar a sua palavra-passe para começar.
        </p>
    </td></tr>

    {{-- Botão principal --}}
    <tr><td style="padding:22px 32px 6px;" align="center">
        <a href="{{ $linkSenha }}" style="display:inline-block;background:#c60a1a;color:#ffffff;text-decoration:none;font-weight:700;font-size:16px;padding:15px 34px;border-radius:12px;">Criar a minha palavra-passe</a>
        <div style="font-size:12px;color:#94a3b8;margin-top:10px;">O botão é válido durante {{ $horas }} horas e só serve uma vez.</div>
    </td></tr>

    {{-- Dados da conta --}}
    <tr><td style="padding:22px 32px 4px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:14px;">
            <tr><td style="padding:18px 20px 6px;font-size:12px;font-weight:700;letter-spacing:.6px;text-transform:uppercase;color:#64748b;">Os seus dados de entrada</td></tr>
            <tr><td style="padding:4px 20px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;">
                    <tr><td style="padding:6px 0;color:#64748b;width:120px;">Email</td><td style="padding:6px 0;font-weight:600;color:#0f172a;">{{ $email }}</td></tr>
                    <tr><td style="padding:6px 0;color:#64748b;">Palavra-passe</td><td style="padding:6px 0;color:#0f172a;">a que criar no botão acima</td></tr>
                    <tr><td style="padding:6px 0;color:#64748b;">Cargo</td><td style="padding:6px 0;font-weight:600;color:#0f172a;">{{ $cargo }}</td></tr>
                    @if($paginas)
                    <tr><td style="padding:6px 0;color:#64748b;vertical-align:top;">Acesso a</td><td style="padding:6px 0;color:#0f172a;">{{ implode(' · ', $paginas) }}</td></tr>
                    @endif
                </table>
            </td></tr>
            <tr><td style="padding:6px 20px 18px;font-size:14px;">
                <span style="color:#64748b;">No computador:</span>
                <a href="{{ $site }}" style="color:#1a56db;font-weight:600;text-decoration:none;">{{ preg_replace('#^https?://#', '', $site) }}</a>
            </td></tr>
        </table>
    </td></tr>

    {{-- App --}}
    <tr><td style="padding:22px 32px 4px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e2e8f0;border-radius:14px;">
            <tr><td align="center" style="padding:20px 20px 4px;">
                <div style="font-size:16px;font-weight:700;color:#0f172a;">Instale a app no telemóvel ou tablet</div>
                <div style="font-size:14px;line-height:1.55;color:#475569;margin-top:4px;">
                    Aponte a câmara para o código, ou abra
                    <a href="{{ $app }}" style="color:#1a56db;font-weight:600;text-decoration:none;">{{ preg_replace('#^https?://#', '', $app) }}</a>
                </div>
            </td></tr>
            <tr><td align="center" style="padding:12px 20px 6px;">
                <img src="{{ $message->embed(public_path('img/qr-app.png')) }}" width="160" height="160" alt="QR code da app" style="display:block;border:0;">
            </td></tr>
            <tr><td style="padding:8px 20px 20px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f8fafc;border-radius:10px;font-size:13px;line-height:1.6;color:#475569;">
                    <tr><td style="padding:10px 14px;"><b style="color:#0f172a;">Android (Chrome):</b> menu ⋮ → <i>Instalar app</i></td></tr>
                    <tr><td style="padding:0 14px 10px;"><b style="color:#0f172a;">iPhone / iPad (Safari):</b> Partilhar ⬆︎ → <i>Adicionar ao ecrã principal</i></td></tr>
                </table>
            </td></tr>
        </table>
    </td></tr>

    {{-- Rodapé --}}
    <tr><td style="padding:26px 32px 30px;">
        <p style="margin:0 0 6px;font-size:13px;line-height:1.6;color:#64748b;">
            Se o botão não abrir, copie este endereço para o navegador:<br>
            <a href="{{ $linkSenha }}" style="color:#1a56db;word-break:break-all;font-size:12px;">{{ $linkSenha }}</a>
        </p>
        <p style="margin:14px 0 0;font-size:12px;color:#94a3b8;">Não esperava este email? Fale com o responsável pelo sistema na sua empresa.</p>
    </td></tr>
</table>
<div style="font-size:12px;color:#94a3b8;margin-top:16px;">FEM · Transporte, Manutenção e Serviços</div>
</td></tr>
</table>
</body>
</html>
