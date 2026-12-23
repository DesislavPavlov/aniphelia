"""Turns a draped garment into a GLB: hems, pocket, cords, soft shadows. Usage: python export.py tee in.npz out.glb"""
import sys, json, struct, math, numpy as np
import bpy  # noqa: brings mathutils
from mathutils import Vector
from mathutils.bvhtree import BVHTree
KIND, SRC, OUT = sys.argv[1:4]
d = np.load(SRC, allow_pickle=True); V, UV, T, PAN, W = d['V'], d['UV'], d['T'], d['PAN'], d['weld']; names = [str(n) for n in d['names']]
seg = {tuple(k.split('|')): np.array(v, int) for k, v in zip(d['segk'], d['segv'])}
sewn = {i for p in d['pairs'] for i in p}
RIB = {'collar', 'cuffL', 'cuffR', 'waist', 'ankleL', 'ankleR'}
# printable areas: panel, centre and largest size in cm of the sewing pattern
REG = {'tee': {'front': ('front', 0, -36, 30, 38), 'back': ('back', 0, -29, 30, 40), 'sleeve': ('sleeveL', 0, -15.2, 9, 9)},
       'long': {'front': ('front', 0, -34, 28, 36), 'back': ('back', 0, -28, 28, 38), 'sleeve': ('sleeveL', 0, -33, 8, 28)},
       'hoodie': {'front': ('front', 0, -26, 28, 20), 'back': ('back', 0, -30, 30, 36), 'sleeve': ('sleeveL', 0, -30, 8, 28)},
       'pants': {'legL': ('frontL', 1, -38, 12, 32), 'legR': ('frontR', -1, -38, 12, 32)}}[KIND]

def tnormals(P, F): return np.cross(P[F[:, 1]]-P[F[:, 0]], P[F[:, 2]]-P[F[:, 0]])
def vnormals(P, F):
    n = np.zeros_like(P); t = tnormals(P, F)
    for c in range(3): np.add.at(n, F[:, c], t)
    return n/(np.linalg.norm(n, axis=1, keepdims=True)+1e-12)
root = np.zeros((W.max()+1, 3)); root[W] = V; N0 = vnormals(root, W[T])[W]

def segdist(P, A, B):
    r = np.full(len(P), 99.)
    for a, b in zip(A, B):
        ab = b-a; t = np.clip(((P-a)@ab)/max(ab@ab, 1e-9), 0, 1); r = np.minimum(r, np.linalg.norm(P-a-t[:, None]*ab, axis=1))
    return r
parts = {}
def part(name, P, U, F, seam, hem, kind): parts[name] = dict(P=P, U=U, F=F, seam=seam, hem=hem, kind=kind)
def turn_in(P, N, U, F, seam, hem, E, depth, thick):
    """folds open edges inwards, so the cloth has a thickness and a lining edge. E: directed boundary edges"""
    ids = sorted({i for e in E for i in e}); k = {v: j for j, v in enumerate(ids)}; out = np.zeros((len(ids), 3)); w = np.zeros(len(ids))
    for t in F:
        for i in t:
            if i in k:
                for j in t:
                    if j not in k: out[k[i]] += P[i]-P[j]; w[k[i]] += 1
    nb = {i: [] for i in ids}
    for a, b in E: nb[a].append(b); nb[b].append(a)
    for _ in range(3): out = np.array([out[k[i]]+sum((out[k[j]] for j in nb[i]), np.zeros(3))*.5 for i in ids])
    n = N[ids]; out -= (out*n).sum(1, keepdims=True)*n; out /= np.linalg.norm(out, axis=1, keepdims=True)+1e-9
    rows = [(.10, .5), (-.05, 1.), (-depth, 1.15)]; base = len(P); m = len(ids); P2, F2 = [P], [F]
    for r, (o, t) in enumerate(rows):
        P2.append(P[ids]+out*o-n*thick*t); a0 = (lambda i: i) if r == 0 else (lambda i, r=r: base+(r-1)*m+k[i])
        F2.append(np.array([q for a, b in E for q in ((b, a0(a) if r == 0 else a0(a), base+r*m+k[a]), (a0(b), base+r*m+k[a], base+r*m+k[b]))] if r == 0 else [q for a, b in E for q in ((a0(b), a0(a), base+r*m+k[a]), (a0(b), base+r*m+k[a], base+r*m+k[b]))]))
    rep = lambda x: np.concatenate([x]+[x[ids]]*3)
    return np.concatenate(P2), rep(U), np.concatenate(F2), rep(seam), rep(hem)
def boundary(F, key=lambda i: i):
    s = {}
    for t in F:
        for a, b in ((t[0], t[1]), (t[1], t[2]), (t[2], t[0])): s[key(a), key(b)] = (a, b)
    return [e for (a, b), e in s.items() if (b, a) not in s]
open_ = boundary(T, lambda i: W[i])
thick = {'tee': .16, 'long': .18, 'hoodie': .34, 'pants': .3}[KIND]
for pi, n in enumerate(names):
    ids = np.where(PAN == pi)[0]; mp = -np.ones(len(V), int); mp[ids] = np.arange(len(ids)); F = mp[T[PAN[T[:, 0]] == pi]]; U = UV[ids]
    sm, hm = [], []
    for (p, s), ix in seg.items():
        if p == n:
            q = UV[ix]; (sm if ix[len(ix)//2] in sewn else hm).append((q[:-1], q[1:]))
    # the closing seam of a rib band is not drawn
    sm = [] if n in RIB else sm
    f = lambda L: np.min([segdist(U, a, b) for a, b in L], 0) if L else np.full(len(U), 99.)
    E = [(mp[a], mp[b]) for a, b in open_ if PAN[a] == pi]; a = (V[ids], N0[ids], U, F, f(sm), f(hm))
    if E: P, U, F, s_, h_ = turn_in(*a, E, 1.6, thick)
    else: P, U, F, s_, h_ = a[0], U, F, a[4], a[5]
    part(n, P, U, F, s_, h_, 1 if n in RIB else 0)
def on(panel, q):
    """point and normal of the garment at pattern position q"""
    pi = names.index(panel); F = T[PAN[T[:, 0]] == pi]; A, B, C = UV[F[:, 0]], UV[F[:, 1]], UV[F[:, 2]]
    den = (B[:, 1]-C[:, 1])*(A[:, 0]-C[:, 0])+(C[:, 0]-B[:, 0])*(A[:, 1]-C[:, 1])
    a = ((B[:, 1]-C[:, 1])*(q[0]-C[:, 0])+(C[:, 0]-B[:, 0])*(q[1]-C[:, 1]))/den; b = ((C[:, 1]-A[:, 1])*(q[0]-C[:, 0])+(A[:, 0]-C[:, 0])*(q[1]-C[:, 1]))/den
    w = np.stack([a, b, 1-a-b], 1); i = np.argmax(w.min(1)); w = np.clip(w[i], 0, 1)
    return w@V[F[i]], w@N0[F[i]]
def cord(name, panel, path, r=.27):
    p = np.array([on(panel, q) for q in path]); c = p[:, 0]+p[:, 1]*(r+.12); M = 6
    t = np.gradient(c, axis=0); t /= np.linalg.norm(t, axis=1, keepdims=True); n = p[:, 1]; b = np.cross(t, n); b /= np.linalg.norm(b, axis=1, keepdims=True); n = np.cross(b, t)
    rad = np.full(len(c), r); rad[-4:-1] = r*1.45; rad[-1] = r*.7
    a = np.arange(M)/M*2*math.pi; P = (c[:, None]+rad[:, None, None]*(np.cos(a)[None, :, None]*n[:, None]+np.sin(a)[None, :, None]*b[:, None])).reshape(-1, 3)
    F = [q for i in range(len(c)-1) for j in range(M) for q in ((i*M+j, i*M+(j+1) % M, i*M+M+j), (i*M+(j+1) % M, i*M+M+(j+1) % M, i*M+M+j))]
    F += [((len(c)-1)*M, (len(c)-1)*M+j, (len(c)-1)*M+j+1) for j in range(1, M-1)]; F = np.array(F)
    if (tnormals(P, F)[0]@(P[F[0]].mean(0)-c[0])) < 0: F = F[:, ::-1]
    part(name, P, np.c_[np.tile(np.arange(M)*.3, len(c)), np.repeat(np.arange(len(c))*.4, M)], F, np.full(len(P), 99.), np.full(len(P), 99.), 2)
if KIND == 'hoodie':
    from matplotlib.path import Path
    pk = np.array([(-10.5, -40), (10.5, -40), (17, -50), (17, -61), (-17, -61), (-17, -50)], float); nx = np.roll(pk, -1, 0)
    F = T[PAN[T[:, 0]] == names.index('front')]; F = F[Path(pk).contains_points(UV[F].mean(1))]; ids = np.unique(F); mp = -np.ones(len(V), int); mp[ids] = np.arange(len(ids)); F = mp[F]; U = UV[ids]
    fix = [0, 2, 3, 4]; o = [1, 5]; ds = segdist(U, pk[fix], nx[fix]); do = segdist(U, pk[o], nx[o])
    lift = .12+.75*np.clip(ds/2.2, 0, 1)**.7*np.clip(1.25-do/14, .5, 1); P = V[ids]+N0[ids]*lift[:, None]
    P, U, F, s_, h_ = turn_in(P, N0[ids], U, F, np.full(len(ids), 99.), np.minimum(ds, do), boundary(F), .9, .2); part('pocket', P, U, F, s_, h_, 0)
    for s, n in ((1, 'cordL'), (-1, 'cordR')): t = np.linspace(0, 1, 26); cord(n, 'front', np.c_[s*(3.1+1.1*np.sin(t*2.6)), -11.6-13.5*t-(s > 0)*1.2*t])
if KIND == 'pants':
    for s, n, p in ((1, 'cordL', 'frontL'), (-1, 'cordR', 'frontR')): t = np.linspace(0, 1, 26); cord(n, p, np.c_[s*(-10.9+1.6*np.sin(t*2.2)), -1.3-13*t-(s > 0)*1.4*t])

# one vertex normal across seams, soft shadows from the whole garment
allP = np.concatenate([p['P'] for p in parts.values()]); off = np.cumsum([0]+[len(p['P']) for p in parts.values()]); allF = np.concatenate([p['F']+o for p, o in zip(parts.values(), off)])
key = np.unique(allP.round(4), axis=0, return_inverse=True)[1].ravel(); r = np.zeros((key.max()+1, 3)); r[key] = allP
F2 = key[allF]; ok = (F2[:, 0] != F2[:, 1]) & (F2[:, 1] != F2[:, 2]) & (F2[:, 0] != F2[:, 2]); N = vnormals(r, F2[ok])[key]
bvh = BVHTree.FromPolygons([Vector(p) for p in allP], allF.tolist())
rs = np.random.default_rng(1); K = 72; g = (np.arange(K)+.5)/K; ph = np.arange(K)*2.399963; hz = np.sqrt(1-g); hr = np.sqrt(g)
AO = np.zeros(len(allP))
for i, (p, n) in enumerate(zip(allP, N)):
    t = np.cross(n, (0, 0, 1) if abs(n[2]) < .9 else (1, 0, 0)); t /= np.linalg.norm(t); b = np.cross(n, t); o = Vector(p+n*.35); h = 0
    for q in (hr*np.cos(ph))[:, None]*t+(hr*np.sin(ph))[:, None]*b+hz[:, None]*n:
        x = bvh.ray_cast(o, Vector(q), 45); h += 1-(0 if x[0] is None else 1-min(x[3]/45, 1)*.6)
    AO[i] = h/K
lap = np.zeros(len(r)); cnt = np.zeros(len(r)); ar = np.zeros(len(r)); ar[key] = AO
for _ in range(2):
    s = np.zeros(len(r)); c = np.zeros(len(r))
    for a, b in ((0, 1), (1, 2), (2, 0)): np.add.at(s, F2[:, a], ar[F2[:, b]]); np.add.at(c, F2[:, a], 1); np.add.at(s, F2[:, b], ar[F2[:, a]]); np.add.at(c, F2[:, b], 1)
    ar = .5*ar+.5*s/np.maximum(c, 1)
AO = ar[key]

to = lambda p: np.stack([p[:, 0], p[:, 2], -p[:, 1]], 1); lo, hi = to(allP).min(0), to(allP).max(0); mid = np.array([0, (lo[1]+hi[1])/2, (lo[2]+hi[2])/2])
buf = bytearray(); views, acc, meshes, nodes = [], [], [], []
def add(a, ct, ty, tgt, norm=False, mm=False):
    while len(buf) % 4: buf.append(0)
    views.append(dict(buffer=0, byteOffset=len(buf), byteLength=a.nbytes, target=tgt)); buf.extend(a.tobytes())
    c = dict(bufferView=len(views)-1, componentType=ct, count=len(a.reshape(-1)) if ty == 'SCALAR' else len(a), type=ty)
    if norm: c['normalized'] = True
    if mm: c['min'], c['max'] = a.min(0).tolist(), a.max(0).tolist()
    acc.append(c); return len(acc)-1
for (n, p), o in zip(parts.items(), off):
    m = len(p['P']); pos = ((to(p['P'])-mid)*.01).astype('<f4'); nr = to(N[o:o+m]).astype('<f4')
    col = np.stack([AO[o:o+m], np.clip(p['seam']/6, 0, 1), np.clip(p['hem']/6, 0, 1), np.full(m, p['kind']/2)], 1); col = np.round(col*255).astype('u1')
    at = dict(POSITION=add(pos, 5126, 'VEC3', 34962, mm=True), NORMAL=add(nr, 5126, 'VEC3', 34962), TEXCOORD_0=add(p['U'].astype('<f4'), 5126, 'VEC2', 34962), COLOR_0=add(col, 5121, 'VEC4', 34962, norm=True))
    meshes.append(dict(name=n, primitives=[dict(attributes=at, indices=add(p['F'].astype('<u2'), 5123, 'SCALAR', 34963))])); nodes.append(dict(name=n, mesh=len(meshes)-1))
j = dict(asset=dict(version='2.0', generator='Aniphelia garment patterns'), scene=0, scenes=[dict(nodes=list(range(len(nodes))), extras=dict(regions={k: dict(panel=v[0], x=v[1], y=v[2], w=v[3], h=v[4]) for k, v in REG.items()}))],
         nodes=nodes, meshes=meshes, accessors=acc, bufferViews=views, buffers=[dict(byteLength=len(buf))])
js = json.dumps(j, separators=(',', ':')).encode(); js += b' '*(-len(js) % 4); buf += b'\0'*(-len(buf) % 4)
open(OUT, 'wb').write(struct.pack('<4sII', b'glTF', 2, 28+len(js)+len(buf))+struct.pack('<I4s', len(js), b'JSON')+js+struct.pack('<I4s', len(buf), b'BIN\0')+buf)
print(KIND, 'verts', len(allP), 'tris', len(allF), 'KB', (28+len(js)+len(buf))//1024, 'size cm', (hi-lo).round(), 'ao', AO.min().round(2), AO.mean().round(2))
