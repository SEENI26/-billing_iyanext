"""The picture beside the sign-in form: laptop, receipt printer, barcode scanner and stock boxes.

blender -b -P design/sign-in/scene.py -- <folder with screen.png and receipt.png> <out.png> [width] [samples]

The page uses it as apps/tenant/public/brand/billing-desk.webp (1500 wide, quality 80) and billing-desk-small.webp
(800 wide, quality 78), both with full-quality transparency; a lower one leaves patches in the shadow.
"""
import math
import sys

import bmesh
import bpy
import numpy as np
from mathutils import Vector

ART, OUT, *rest = sys.argv[sys.argv.index('--') + 1:]
WIDTH, SAMPLES = int(rest[0]) if rest else 1600, int(rest[1]) if len(rest) > 1 else 200
bpy.ops.wm.read_factory_settings(use_empty=True)
scene = bpy.context.scene


def rgb(hex_):
    c = [int(hex_[i:i + 2], 16) / 255 for i in (1, 3, 5)]
    return (*[x / 12.92 if x <= 0.04045 else ((x + 0.055) / 1.055) ** 2.4 for x in c], 1)


def material(name, colour, rough=0.45, metal=0.0, coat=0.0, glow=0.0):
    m = bpy.data.materials.new(name)
    m.use_nodes = True
    b = m.node_tree.nodes['Principled BSDF']
    b.inputs['Base Color'].default_value = rgb(colour)
    b.inputs['Roughness'].default_value = rough
    b.inputs['Metallic'].default_value = metal
    b.inputs['Coat Weight'].default_value = coat
    if glow:
        b.inputs['Emission Color'].default_value = rgb(colour)
        b.inputs['Emission Strength'].default_value = glow
    return m


def picture(name, file, glow):
    """A material showing an image; `glow` 1 lights itself like a screen, 0 is paper."""
    m = material(name, '#ffffff', 0.6)
    nodes, links = m.node_tree.nodes, m.node_tree.links
    image = nodes.new('ShaderNodeTexImage')
    image.image = bpy.data.images.load(f'{ART}/{file}')
    b = nodes['Principled BSDF']
    if glow:
        b.inputs['Base Color'].default_value = (0, 0, 0, 1)
        b.inputs['Roughness'].default_value = 0.25
        b.inputs['Specular IOR Level'].default_value = 0.15
        b.inputs['Emission Strength'].default_value = glow
        links.new(image.outputs['Color'], b.inputs['Emission Color'])
    else:
        links.new(image.outputs['Color'], b.inputs['Base Color'])
    return m


ALU = material('aluminium', '#d3dae6', 0.32, 0.85)
DECK = material('deck', '#c3ccdb', 0.38, 0.8)
KEY = material('key', '#1c2942', 0.5)
BEZEL = material('bezel', '#0b1428', 0.25, 0, 0.5)
NAVY = material('navy plastic', '#1b2f59', 0.42, 0, 0.25)
NAVY2 = material('navy plastic light', '#2a4378', 0.45, 0, 0.2)
DARK = material('dark', '#0a1223', 0.5)
RUBBER = material('blue grip', '#2f6bea', 0.5)
GLASS = material('window', '#0a1a3c', 0.08, 0, 1)
LED = material('led', '#35e0a1', 0.4, 0, 0, 4)
CARD = material('cardboard', '#d9a066', 0.85)
CARD2 = material('cardboard light', '#e4b27d', 0.85)
TAPE = material('tape', '#f0d3a8', 0.35)
LABEL = material('label', '#ffffff', 0.6)
SCREEN = picture('screen', 'screen.png', 1.0)
PAPER = picture('receipt', 'receipt.png', 0)


def finish(o, mat, parent=None, bevel=0.0, segments=5, smooth=True):
    if mat:
        o.data.materials.append(mat)
    if bevel:
        b = o.modifiers.new('bevel', 'BEVEL')
        b.width, b.segments, b.limit_method = bevel, segments, 'ANGLE'
    if smooth:
        for p in o.data.polygons:
            p.use_smooth = True
        o.modifiers.new('normals', 'WEIGHTED_NORMAL')
    if parent:
        o.parent = parent
    return o


def mesh(name, verts, faces, uvs=None):
    me = bpy.data.meshes.new(name)
    me.from_pydata(verts, [], faces)
    if uvs:
        layer = me.uv_layers.new()
        for loop in me.loops:
            layer.data[loop.index].uv = uvs[loop.vertex_index]
    o = bpy.data.objects.new(name, me)
    scene.collection.objects.link(o)
    return o


def box(name, size, at, mat, parent=None, bevel=0.0, turn=(0, 0, 0), segments=5):
    x, y, z = (s / 2 for s in size)
    v = [(-x, -y, -z), (x, -y, -z), (x, y, -z), (-x, y, -z), (-x, -y, z), (x, -y, z), (x, y, z), (-x, y, z)]
    o = mesh(name, v, [(0, 3, 2, 1), (4, 5, 6, 7), (0, 1, 5, 4), (1, 2, 6, 5), (2, 3, 7, 6), (3, 0, 4, 7)])
    o.location, o.rotation_euler = at, turn
    return finish(o, mat, parent, bevel, segments)


def slab(name, w, d, h, r, at, mat, parent=None, turn=(0, 0, 0), bevel=0.02):
    """A plate with rounded corners, lying flat."""
    ring = []
    for cx, cy, a0 in ((w / 2 - r, d / 2 - r, 0), (-w / 2 + r, d / 2 - r, 90), (-w / 2 + r, -d / 2 + r, 180), (w / 2 - r, -d / 2 + r, 270)):
        ring += [(cx + r * math.cos(math.radians(a0 + a)), cy + r * math.sin(math.radians(a0 + a))) for a in range(0, 91, 10)]
    n = len(ring)
    v = [(x, y, -h / 2) for x, y in ring] + [(x, y, h / 2) for x, y in ring]
    o = mesh(name, v, [tuple(reversed(range(n))), tuple(range(n, 2 * n))] + [(i, (i + 1) % n, n + (i + 1) % n, n + i) for i in range(n)])
    o.location, o.rotation_euler = at, turn
    return finish(o, mat, parent, bevel, 3)


def loft(name, stations, mat, parent=None, power=3.2, steps=32):
    """A body through cross-sections in the x-z plane: (x, z, tilt in degrees, height, width)."""
    v = []
    for x, z, tilt, h, w in stations:
        c, s = math.cos(math.radians(tilt)), math.sin(math.radians(tilt))
        for i in range(steps):
            a = 2 * math.pi * i / steps
            u = math.copysign(abs(math.cos(a)) ** (2 / power), math.cos(a)) * h / 2
            t = math.copysign(abs(math.sin(a)) ** (2 / power), math.sin(a)) * w / 2
            v.append((x - s * u, t, z + c * u))
    f = [tuple(range(steps)), tuple(reversed(range(len(v) - steps, len(v))))]
    for k in range(len(stations) - 1):
        for i in range(steps):
            j = (i + 1) % steps
            f.append((k * steps + i, (k + 1) * steps + i, (k + 1) * steps + j, k * steps + j))
    o = mesh(name, v, f)
    bm = bmesh.new()
    bm.from_mesh(o.data)
    bmesh.ops.recalc_face_normals(bm, faces=bm.faces)
    bm.to_mesh(o.data)
    bm.free()
    return finish(o, mat, parent, 0.035, 4)


def group(name, at, turn=0.0):
    e = bpy.data.objects.new(name, None)
    scene.collection.objects.link(e)
    e.location, e.rotation_euler = at, (0, 0, math.radians(turn))
    return e


# ---- Laptop: 3.5 wide, screen 16:10
laptop = group('laptop', (0.05, 0.1, 0), 9)
slab('base', 3.6, 2.3, 0.11, 0.16, (0, 0, 0.085), ALU, laptop, bevel=0.03)
slab('deck', 3.2, 1.02, 0.012, 0.05, (0, 0.36, 0.142), DECK, laptop, bevel=0.004)
slab('pad', 1.15, 0.68, 0.008, 0.05, (0, -0.66, 0.143), DECK, laptop, bevel=0.003)
for row in range(5):
    for col in range(14):
        if row == 0 and 3 <= col <= 9:
            continue
        box('key', (0.195, 0.165, 0.03), (-1.45 + col * 0.223, -0.04 + row * 0.2, 0.158), KEY, laptop, 0.012, segments=2)
box('space', (1.53, 0.165, 0.03), (-1.45 + 6 * 0.223, -0.04, 0.158), KEY, laptop, 0.012, segments=2)
lid = bpy.data.objects.new('lid', None); scene.collection.objects.link(lid)
lid.parent, lid.location, lid.rotation_euler = laptop, (0, 1.12, 0.14), (math.radians(-14), 0, 0)
slab('shell', 3.6, 2.36, 0.07, 0.14, (0, 0.04, 1.18), ALU, lid, (math.radians(90), 0, 0), 0.02)
slab('bezel', 3.54, 2.30, 0.012, 0.12, (0, 0, 1.18), BEZEL, lid, (math.radians(90), 0, 0), 0.004)
w, h = 3.36, 2.10
finish(mesh('display', [(-w / 2, -0.0095, 1.2 - h / 2), (w / 2, -0.0095, 1.2 - h / 2), (w / 2, -0.0095, 1.2 + h / 2), (-w / 2, -0.0095, 1.2 + h / 2)], [(0, 1, 2, 3)], [(0, 0), (1, 0), (1, 1), (0, 1)]), SCREEN, lid, smooth=False)

# ---- Receipt printer
printer = group('printer', (2.12, -0.72, 0), -13)
box('body', (1.42, 1.5, 0.74), (0, 0, 0.40), NAVY, printer, 0.13, segments=8)
box('lid', (1.24, 0.92, 0.10), (0, 0.18, 0.80), NAVY2, printer, 0.045)
box('slot', (1.08, 0.13, 0.05), (0, -0.36, 0.765), DARK, printer, 0.015)
box('cutter', (1.08, 0.05, 0.05), (0, -0.445, 0.785), ALU, printer, 0.012)
box('front', (1.0, 0.03, 0.26), (0, -0.752, 0.36), NAVY2, printer, 0.014)
for i in range(3):
    box('led', (0.075, 0.02, 0.04), (-0.38 + i * 0.13, -0.772, 0.40), LED if i == 0 else RUBBER, printer, 0.008, segments=2)
box('feet', (1.2, 1.25, 0.06), (0, 0, 0.03), DARK, printer, 0.02)

# The receipt rises from the slot and curls back; its length keeps the picture's proportions.
PW = 0.98; LENGTH = PW * 1000 / 640; N = 60
y, z, verts, uvs = -0.37, 0.76, [], []
for i in range(N + 1):
    f = i / N
    angle = math.radians(99 - 6 * f + 62 * f ** 3)
    for side in (-1, 1):
        verts.append((side * PW / 2, y, z)); uvs.append(((side + 1) / 2, f))
    y += math.cos(angle) * LENGTH / N; z += math.sin(angle) * LENGTH / N
paper = finish(mesh('paper', verts, [(2 * i, 2 * i + 1, 2 * i + 3, 2 * i + 2) for i in range(N)], uvs), PAPER, printer)
paper.modifiers.new('thick', 'SOLIDIFY').thickness = 0.006

# ---- Barcode scanner, standing on its handle's foot, looking right
scanner = group('scanner', (-1.72, -1.52, 0), -24)
scanner.scale = (0.84,) * 3
slab('collar', 0.44, 0.38, 0.07, 0.14, (-0.21, 0, 0.09), DARK, scanner, bevel=0.025)
handle = [(-0.215, 0.07), (-0.165, 0.34), (-0.115, 0.58), (-0.06, 0.82), (0.0, 1.02)]
for name, grow, mat, part in (('grip', 0.0, NAVY, handle), ('pad', 0.018, RUBBER, handle[1:4])):
    st = []
    for i, (x, z) in enumerate(part):
        k = i / (len(part) - 1)
        st.append((x - (0.05 if mat is RUBBER else 0), z, -78, 0.27 + 0.05 * k + grow - (0.07 if mat is RUBBER else 0), 0.25 + 0.03 * k + grow))
    loft(name, st, mat, scanner)
loft('head', [(-0.46, 1.17, 12, 0.24, 0.30), (-0.36, 1.18, 9, 0.35, 0.39), (0.0, 1.20, 3, 0.41, 0.43), (0.36, 1.20, -2, 0.42, 0.50), (0.66, 1.18, -5, 0.44, 0.60), (0.74, 1.17, -5, 0.42, 0.58)], NAVY, scanner, 3.6)
loft('rim', [(0.60, 1.183, -5, 0.475, 0.635), (0.70, 1.174, -5, 0.475, 0.635)], RUBBER, scanner, 3.6)
loft('window', [(0.735, 1.17, -5, 0.33, 0.49), (0.752, 1.169, -5, 0.33, 0.49)], GLASS, scanner, 4)
loft('trigger', [(0.10, 0.99, -70, 0.06, 0.11), (0.135, 0.88, -84, 0.09, 0.12), (0.10, 0.75, -104, 0.06, 0.10)], RUBBER, scanner)
loft('top', [(-0.22, 1.392, 6, 0.03, 0.20), (0.22, 1.417, 1, 0.03, 0.23)], NAVY2, scanner)
box('ready', (0.10, 0.05, 0.02), (0.0, 0, 1.425), LED, scanner, 0.008, segments=2)
slab('stand', 0.80, 0.62, 0.07, 0.24, (-0.12, 0, 0.036), NAVY, scanner, bevel=0.025)


def carton(name, size, at, turn, mat):
    g = group(name, at, turn)
    x, y, z = size
    box(name, size, (0, 0, z / 2), mat, g, 0.018, segments=3)
    box('tape', (0.17, y + 0.008, 0.006), (0, 0, z + 0.001), TAPE, g)
    box('tape front', (0.17, 0.006, z * 0.26), (0, -y / 2 - 0.002, z * 0.87), TAPE, g)
    box('label', (x * 0.32, 0.006, z * 0.26), (x * 0.27, -y / 2 - 0.002, z * 0.26), LABEL, g)
    for i in range(7):
        box('line', (0.008 + 0.006 * (i % 3), 0.004, z * 0.13), (x * 0.27 - x * 0.12 + i * x * 0.04, -y / 2 - 0.006, z * 0.27), DARK, g)


carton('carton', (1.25, 1.05, 0.92), (-2.32, 0.62, 0), 7, CARD)
carton('carton', (0.92, 0.80, 0.68), (-2.22, 0.70, 0.92), -6, CARD2)

# ---- Floor that only catches shadow, light, camera
floor = mesh('floor', [(-20, -20, 0), (20, -20, 0), (20, 20, 0), (-20, 20, 0)], [(0, 1, 2, 3)])
floor.is_shadow_catcher = True


def lamp(name, at, to, size, power, colour='#ffffff'):
    d = bpy.data.lights.new(name, 'AREA')
    d.size, d.energy, d.color = size, power, rgb(colour)[:3]
    o = bpy.data.objects.new(name, d); scene.collection.objects.link(o)
    o.location = at
    o.rotation_euler = (Vector(to) - Vector(at)).to_track_quat('-Z', 'Y').to_euler()


lamp('key', (-4.5, -5, 7), (0, 0, 0.6), 4.5, 520, '#fff8ef')
lamp('fill', (6, -5, 4), (0.8, 0, 0.6), 5, 230, '#dbe8ff')
lamp('rim', (1, 6, 6), (0, 0, 1), 5, 380, '#cfe0ff')
world = bpy.data.worlds.new('w'); scene.world = world; world.use_nodes = True
world.node_tree.nodes['Background'].inputs[0].default_value = rgb('#e6eefc')
world.node_tree.nodes['Background'].inputs[1].default_value = 0.55

cam = bpy.data.cameras.new('cam'); cam.lens = 62
eye = bpy.data.objects.new('cam', cam); scene.collection.objects.link(eye)
eye.location = (0.55, -11.2, 3.75)
eye.rotation_euler = (Vector((0.02, 0, 1.06)) - eye.location).to_track_quat('-Z', 'Y').to_euler()
scene.camera = eye

r = scene.render
r.engine, r.film_transparent = 'CYCLES', True
r.resolution_x, r.resolution_y = WIDTH, round(WIDTH * 0.6)
r.image_settings.file_format, r.image_settings.color_mode = 'PNG', 'RGBA'
scene.view_settings.view_transform = 'Standard'
scene.cycles.samples, scene.cycles.use_denoising = SAMPLES, True
prefs = bpy.context.preferences.addons['cycles'].preferences
try:
    prefs.compute_device_type = 'METAL'; prefs.get_devices()
    for d in prefs.devices: d.use = True
    scene.cycles.device = 'GPU'
except TypeError:
    pass
r.filepath = OUT
bpy.ops.render.render(write_still=True)

# The shadow: navy instead of black, gone before the picture's edge. Then cut away the empty border.
image = bpy.data.images.load(OUT)
W, H = image.size
px = np.empty(W * H * 4, dtype=np.float32)
image.pixels.foreach_get(px)
px = px.reshape(H, W, 4)
shadow = np.clip(1 - px[..., :3].max(axis=2) / 0.10, 0, 1) * (px[..., 3] < 0.985)
gx, gy = np.meshgrid(np.linspace(0, 1, W), np.linspace(0, 1, H))
ease = lambda t: np.clip(t, 0, 1) ** 2 * (3 - 2 * np.clip(t, 0, 1))
fade = ease(np.minimum(gx, 1 - gx) / 0.13) * ease(gy / 0.13) * ease((0.62 - gy) / 0.2)
px[..., 3] *= 1 - shadow * (1 - np.clip(px[..., 3] * 1.05 - 0.05, 0, 1) / np.maximum(px[..., 3], 1e-4) * 0.75 * fade)
px[..., :3] = px[..., :3] * (1 - shadow[..., None]) + np.array([0.06, 0.13, 0.33]) * shadow[..., None]
rows, cols = np.where((px[..., 3] > 0.012).any(axis=1))[0], np.where((px[..., 3] > 0.012).any(axis=0))[0]
px = px[rows[0]:rows[-1] + 1, cols[0]:cols[-1] + 1]
cut = bpy.data.images.new('cut', px.shape[1], px.shape[0], alpha=True)
cut.pixels.foreach_set(px.astype(np.float32).ravel())
cut.filepath_raw, cut.file_format = OUT, 'PNG'
cut.save()
