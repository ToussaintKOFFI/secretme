document.addEventListener('DOMContentLoaded', () => {
  const panel = document.querySelector('[data-profile-sharing]');
  if (!panel) return;

  const profileUrl = panel.dataset.profileUrl || '';
  const pseudonym = panel.dataset.profilePseudonym || 'SecretMe';
  const displayName = panel.dataset.profileName || pseudonym;
  const preview = panel.querySelector('[data-share-preview]');
  const status = panel.querySelector('[data-share-status]');
  const templateButtons = [...panel.querySelectorAll('[data-share-template]')];
  let shareText = templateButtons.find((button) => button.getAttribute('aria-pressed') === 'true')?.dataset.shareTemplate || '';

  const setStatus = (message) => { if (status) status.textContent = message; };
  const fullMessage = () => `${shareText}\n\nEnvoie-moi un message anonyme :\n${profileUrl}`;

  const copyText = async (value) => {
    if (navigator.clipboard?.writeText) {
      await navigator.clipboard.writeText(value);
      return;
    }
    const temporary = document.createElement('textarea');
    temporary.value = value;
    temporary.setAttribute('readonly', '');
    temporary.style.position = 'fixed';
    temporary.style.opacity = '0';
    document.body.append(temporary);
    temporary.select();
    const copied = document.execCommand('copy');
    temporary.remove();
    if (!copied) throw new Error('Le presse-papiers est indisponible.');
  };

  const refreshShareContent = () => {
    const message = fullMessage();
    const whatsapp = panel.querySelector('[data-share-network="whatsapp"]');
    const facebook = panel.querySelector('[data-share-network="facebook"]');
    const telegram = panel.querySelector('[data-share-network="telegram"]');
    if (whatsapp) whatsapp.href = `https://wa.me/?text=${encodeURIComponent(message)}`;
    if (facebook) facebook.href = `https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(profileUrl)}`;
    if (telegram) telegram.href = `https://t.me/share/url?url=${encodeURIComponent(profileUrl)}&text=${encodeURIComponent(shareText)}`;
    if (preview) preview.textContent = `${shareText}\n\nEnvoie-moi un message anonyme :\n${profileUrl}`;
  };

  templateButtons.forEach((button) => button.addEventListener('click', () => {
    shareText = button.dataset.shareTemplate || '';
    templateButtons.forEach((item) => item.setAttribute('aria-pressed', String(item === button)));
    refreshShareContent();
    setStatus('Ton texte de partage est prêt.');
  }));
  refreshShareContent();

  panel.querySelector('[data-copy-share-message]')?.addEventListener('click', async () => {
    try {
      await copyText(fullMessage());
      setStatus('Texte et lien copiés.');
    } catch {
      setStatus('Impossible de copier le texte sur cet appareil.');
    }
  });

  panel.querySelector('[data-native-share]')?.addEventListener('click', async () => {
    try {
      if (navigator.share) {
        await navigator.share({ title: `Le lien SecretMe de @${pseudonym}`, text: shareText, url: profileUrl });
      } else {
        await copyText(fullMessage());
        setStatus('Le menu de partage n’est pas disponible; le texte et le lien sont copiés.');
      }
    } catch (error) {
      if (error?.name !== 'AbortError') setStatus('Le partage n’a pas abouti. Réessaie.');
    }
  });

  const roundedRect = (context, x, y, width, height, radius) => {
    const r = Math.min(radius, width / 2, height / 2);
    context.beginPath();
    context.moveTo(x + r, y);
    context.arcTo(x + width, y, x + width, y + height, r);
    context.arcTo(x + width, y + height, x, y + height, r);
    context.arcTo(x, y + height, x, y, r);
    context.arcTo(x, y, x + width, y, r);
    context.closePath();
  };

  const wrapText = (context, value, maxWidth) => {
    const words = value.trim().split(/\s+/).filter(Boolean);
    const lines = [];
    let line = '';
    words.forEach((word) => {
      if (context.measureText(word).width > maxWidth) {
        if (line) lines.push(line);
        line = '';
        let chunk = '';
        [...word].forEach((character) => {
          if (chunk && context.measureText(chunk + character).width > maxWidth) {
            lines.push(chunk);
            chunk = character;
          } else chunk += character;
        });
        line = chunk;
      } else {
        const candidate = line ? `${line} ${word}` : word;
        if (line && context.measureText(candidate).width > maxWidth) {
          lines.push(line);
          line = word;
        } else line = candidate;
      }
    });
    if (line) lines.push(line);
    return lines;
  };

  const drawStoryCard = () => {
    const canvas = document.createElement('canvas');
    canvas.width = 1080;
    canvas.height = 1920;
    const context = canvas.getContext('2d');
    if (!context) throw new Error('Le rendu de la carte n’est pas disponible.');

    context.fillStyle = '#100a18';
    context.fillRect(0, 0, canvas.width, canvas.height);
    const glow = context.createRadialGradient(850, 310, 12, 850, 310, 720);
    glow.addColorStop(0, 'rgba(144, 55, 196, .38)');
    glow.addColorStop(1, 'rgba(144, 55, 196, 0)');
    context.fillStyle = glow;
    context.fillRect(0, 0, canvas.width, canvas.height);
    const lowerGlow = context.createRadialGradient(120, 1510, 0, 120, 1510, 640);
    lowerGlow.addColorStop(0, 'rgba(95, 44, 137, .24)');
    lowerGlow.addColorStop(1, 'rgba(95, 44, 137, 0)');
    context.fillStyle = lowerGlow;
    context.fillRect(0, 0, canvas.width, canvas.height);

    roundedRect(context, 54, 54, 972, 1812, 44);
    context.strokeStyle = 'rgba(222, 185, 245, .32)';
    context.lineWidth = 2;
    context.stroke();
    context.fillStyle = '#f5eafa';
    context.font = '600 40px Arial, sans-serif';
    context.fillText('SecretMe', 100, 146);
    context.fillStyle = '#c9a5e5';
    context.font = '500 22px Arial, sans-serif';
    context.fillText('UN ESPACE POUR LES MOTS SANS FILTRE', 100, 218);

    context.fillStyle = 'rgba(216, 169, 248, .84)';
    context.font = '600 23px Arial, sans-serif';
    context.fillText('UNE INVITATION DE', 100, 480);
    context.fillStyle = '#fff7ff';
    context.font = '600 76px Georgia, serif';
    const nameLines = wrapText(context, displayName, 850).slice(0, 2);
    nameLines.forEach((line, index) => context.fillText(line, 100, 584 + index * 94));
    context.fillStyle = '#c9a5e5';
    context.font = '500 34px Arial, sans-serif';
    context.fillText(`@${pseudonym}`, 100, 584 + nameLines.length * 94 + 5);

    const quoteTop = 890;
    context.fillStyle = '#e8d8f1';
    context.font = '500 54px Georgia, serif';
    const quoteLines = wrapText(context, shareText, 830).slice(0, 5);
    quoteLines.forEach((line, index) => context.fillText(line, 100, quoteTop + index * 74));

    const inviteTop = Math.max(1320, quoteTop + quoteLines.length * 74 + 94);
    context.fillStyle = '#c9a5e5';
    context.font = '600 22px Arial, sans-serif';
    context.fillText('ENVOIE-MOI UN MESSAGE ANONYME', 100, inviteTop);
    roundedRect(context, 92, inviteTop + 28, 896, 150, 22);
    context.fillStyle = 'rgba(255,255,255,.055)';
    context.fill();
    context.strokeStyle = 'rgba(216,169,248,.24)';
    context.stroke();
    context.fillStyle = '#f5eafa';
    context.font = '500 27px Arial, sans-serif';
    wrapText(context, profileUrl, 830).slice(0, 3).forEach((line, index) => context.fillText(line, 124, inviteTop + 88 + index * 37));

    context.fillStyle = '#b8a8c2';
    context.font = '400 25px Arial, sans-serif';
    context.fillText('Tu peux tout me dire. Ton identité reste cachée.', 100, 1714);
    context.fillStyle = '#d5b0ed';
    context.font = '600 27px Arial, sans-serif';
    context.fillText('secretme', 100, 1790);
    return canvas;
  };

  const storyCardBlob = () => new Promise((resolve, reject) => {
    try {
      drawStoryCard().toBlob((blob) => blob ? resolve(blob) : reject(new Error('La carte n’a pas pu être créée.')), 'image/png');
    } catch (error) {
      reject(error);
    }
  });

  const downloadBlob = (blob) => {
    const objectUrl = URL.createObjectURL(blob);
    const anchor = document.createElement('a');
    anchor.href = objectUrl;
    anchor.download = `secretme-story-${pseudonym.replace(/[^a-z0-9_-]/gi, '-')}.png`;
    document.body.append(anchor);
    anchor.click();
    anchor.remove();
    window.setTimeout(() => URL.revokeObjectURL(objectUrl), 15000);
  };

  panel.querySelector('[data-story-download]')?.addEventListener('click', async () => {
    try {
      const blob = await storyCardBlob();
      downloadBlob(blob);
      setStatus('Carte Story téléchargée.');
    } catch {
      setStatus('Impossible de créer la carte sur cet appareil.');
    }
  });

  panel.querySelectorAll('[data-story-share]').forEach((button) => button.addEventListener('click', async () => {
    const platform = button.dataset.storyShare || 'ta Story';
    let blob = null;
    try {
      blob = await storyCardBlob();
      if (typeof File === 'undefined') {
        downloadBlob(blob);
        setStatus(`Carte téléchargée. Ajoute-la à ta Story ${platform}.`);
        return;
      }
      const file = new File([blob], `secretme-story-${pseudonym}.png`, { type: 'image/png' });
      if (navigator.share && navigator.canShare?.({ files: [file] })) {
        await navigator.share({ files: [file], title: `SecretMe · @${pseudonym}`, text: fullMessage() });
        setStatus('La carte est passée au menu de partage. Choisis l’application de destination.');
      } else {
        downloadBlob(blob);
        setStatus(`Carte téléchargée. Ajoute-la à ta Story ${platform}.`);
      }
    } catch (error) {
      if (error?.name === 'AbortError') return;
      if (blob) downloadBlob(blob);
      setStatus(blob ? `Carte téléchargée. Ajoute-la à ta Story ${platform}.` : 'Impossible de créer la carte sur cet appareil.');
    }
  }));
});
