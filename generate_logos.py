import os
import base64
from PIL import Image, ImageFilter
import numpy as np

base_dir = os.path.dirname(os.path.abspath(__file__))
assets_dir = os.path.join(base_dir, 'assets', 'images')
src_img_path = os.path.join(assets_dir, 'logo Tani Mart.png')

# Open original logo
img = Image.open(src_img_path).convert('RGBA')
arr = np.array(img, dtype=np.float32)

# Make background transparent
rgb = arr[:, :, :3]
diff_from_white = 255.0 - np.min(rgb, axis=2)
alpha = np.clip((diff_from_white - 8.0) * (255.0 / 25.0), 0, 255)

alpha_norm = np.maximum(alpha / 255.0, 1e-4)
for c in range(3):
    channel = arr[:, :, c]
    unblended = (channel - 255.0 * (1.0 - alpha_norm)) / alpha_norm
    arr[:, :, c] = np.clip(unblended, 0, 255)

arr[:, :, 3] = alpha
transparent_img = Image.fromarray(arr.astype(np.uint8))
transparent_img.save(os.path.join(assets_dir, 'logo-transparent.png'), 'PNG')

# 1. Full logo (vertical stacked)
full = transparent_img.crop((200, 195, 1050, 1005))
full.save(os.path.join(assets_dir, 'logo-full.png'), 'PNG')

# 2. Square Emblem (Icon)
emblem = transparent_img.crop((340, 195, 890, 760))
ew, eh = emblem.size
max_dim = max(ew, eh)
pad = 30
square_emblem = Image.new('RGBA', (max_dim + pad * 2, max_dim + pad * 2), (0, 0, 0, 0))
square_emblem.paste(emblem, (pad + (max_dim - ew) // 2, pad + (max_dim - eh) // 2), emblem)
square_icon = square_emblem.resize((512, 512), Image.Resampling.LANCZOS)
square_icon.save(os.path.join(assets_dir, 'logo-icon.png'), 'PNG')

# 3. Horizontal Logo (for Navbar, Headers)
text_and_sub = transparent_img.crop((205, 770, 1045, 1005))

target_emblem_h = 240
target_emblem_w = int(emblem.width * (target_emblem_h / emblem.height))
emblem_resized = emblem.resize((target_emblem_w, target_emblem_h), Image.Resampling.LANCZOS)

target_text_h = 200
target_text_w = int(text_and_sub.width * (target_text_h / text_and_sub.height))
text_resized = text_and_sub.resize((target_text_w, target_text_h), Image.Resampling.LANCZOS)

gap = 30
total_w = target_emblem_w + gap + target_text_w + 30
total_h = max(target_emblem_h, target_text_h) + 20

# Horizontal light background logo
horiz_light = Image.new('RGBA', (total_w, total_h), (0, 0, 0, 0))
horiz_light.paste(emblem_resized, (15, (total_h - target_emblem_h) // 2), emblem_resized)
horiz_light.paste(text_resized, (15 + target_emblem_w + gap, (total_h - target_text_h) // 2), text_resized)
horiz_light.save(os.path.join(assets_dir, 'logo-horizontal.png'), 'PNG')

# Horizontal dark background logo (white text version)
text_arr = np.array(text_resized, dtype=np.float32)
r = text_arr[:, :, 0]
g = text_arr[:, :, 1]
b = text_arr[:, :, 2]
a = text_arr[:, :, 3]

H, W = text_arr.shape[:2]
white_arr = text_arr.copy()
for y in range(H):
    for x in range(W):
        if a[y, x] > 15:
            pr, pg, pb = r[y, x], g[y, x], b[y, x]
            # Orange for "Mart"
            if pr > 140 and pg > 65 and pb < 90:
                white_arr[y, x, 0] = np.clip(pr * 1.12, 0, 255)
                white_arr[y, x, 1] = np.clip(pg * 1.15, 0, 255)
                white_arr[y, x, 2] = np.clip(pb * 1.0, 0, 255)
            # Leaf over 'i' in 'Tani'
            elif pg > 85 and pg > pr + 15 and y < H * 0.38 and (W * 0.27 < x < W * 0.43):
                white_arr[y, x, 0] = 52
                white_arr[y, x, 1] = 211
                white_arr[y, x, 2] = 153
            else:
                # 'Tani' letters and tagline become pure white
                white_arr[y, x, 0] = 255
                white_arr[y, x, 1] = 255
                white_arr[y, x, 2] = 255

white_text_img = Image.fromarray(white_arr.astype(np.uint8))
horiz_dark = Image.new('RGBA', (total_w, total_h), (0, 0, 0, 0))
horiz_dark.paste(emblem_resized, (15, (total_h - target_emblem_h) // 2), emblem_resized)
horiz_dark.paste(white_text_img, (15 + target_emblem_w + gap, (total_h - target_text_h) // 2), white_text_img)
horiz_dark.save(os.path.join(assets_dir, 'logo-horizontal-white.png'), 'PNG')

def to_b64(path):
    with open(path, 'rb') as f:
        return 'data:image/png;base64,' + base64.b64encode(f.read()).decode('utf-8')

# Write SVGs
b64_light = to_b64(os.path.join(assets_dir, 'logo-horizontal.png'))
svg_logo = f'''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {total_w} {total_h}" width="{total_w}" height="{total_h}">
  <image href="{b64_light}" width="{total_w}" height="{total_h}" />
</svg>'''
with open(os.path.join(assets_dir, 'logo.svg'), 'w', encoding='utf-8') as f:
    f.write(svg_logo)

b64_dark = to_b64(os.path.join(assets_dir, 'logo-horizontal-white.png'))
svg_logo_white = f'''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {total_w} {total_h}" width="{total_w}" height="{total_h}">
  <image href="{b64_dark}" width="{total_w}" height="{total_h}" />
</svg>'''
with open(os.path.join(assets_dir, 'logo-white.svg'), 'w', encoding='utf-8') as f:
    f.write(svg_logo_white)

b64_icon = to_b64(os.path.join(assets_dir, 'logo-icon.png'))
svg_icon = f'''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" width="512" height="512">
  <image href="{b64_icon}" width="512" height="512" />
</svg>'''
with open(os.path.join(assets_dir, 'logo-icon.svg'), 'w', encoding='utf-8') as f:
    f.write(svg_icon)

print(f"Successfully processed and generated all logos! Total size: {total_w}x{total_h}")
