# Parses raw mail messages (read from a file of messages or a Laravel log) into JSON: to, subject, text, attachments.
import sys, json, email, re
from email import policy

def parse(raw):
    msg = email.message_from_bytes(raw, policy=policy.default)
    text, html, atts = '', '', []
    for part in msg.walk():
        if part.is_multipart(): continue
        name = part.get_filename()
        ctype = part.get_content_type()
        if name or ctype == 'application/pdf':
            body = part.get_payload(decode=True) or b''
            atts.append({'name': name, 'type': ctype, 'size': len(body)})
        elif ctype == 'text/plain': text += part.get_content()
        elif ctype == 'text/html': html += part.get_content()
    html = re.sub(r'(?is)<a\s[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>', lambda m: m.group(2) + ' ' + m.group(1) + ' ', html)
    plain = text or re.sub(r'<[^>]+>', ' ', re.sub(r'(?s)<(style|head)[^>]*>.*?</\1>', ' ', html))
    plain = re.sub(r'&nbsp;', ' ', plain)
    return {'to': str(msg['To'] or msg['X-Envelope-To'] or ''), 'cc': str(msg['Cc'] or ''), 'bcc': str(msg['Bcc'] or ''), 'from': str(msg['From'] or ''), 'replyTo': str(msg['Reply-To'] or ''), 'subject': str(msg['Subject'] or ''), 'text': re.sub(r'\s+', ' ', plain).strip(), 'hasHtml': bool(html), 'attachments': atts}

mode, path = sys.argv[1], sys.argv[2]
offset = int(sys.argv[3]) if len(sys.argv) > 3 else 0
out = []
if mode == 'eml':
    import glob, os
    for f in sorted(glob.glob(path + '/*.eml')):
        if int(os.path.basename(f)[:5]) <= offset: continue
        d = parse(open(f, 'rb').read()); d['file'] = os.path.basename(f); out.append(d)
else:  # laravel log: messages start after "local.DEBUG: " and run to the next "[date]" line
    data = open(path, 'rb').read()[offset:]
    for chunk in re.split(rb'(?m)^\[\d{4}-\d\d-\d\d \d\d:\d\d:\d\d\] \w+\.\w+: ', data)[1:]:
        if not chunk.startswith(b'From:'): continue
        out.append(parse(chunk))
print(json.dumps(out))
