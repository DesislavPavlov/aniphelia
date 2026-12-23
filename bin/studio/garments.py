"""Makes the studio's garments: sewing patterns in cm, sewn around a mannequin with Blender's cloth simulation.
Usage: python garments.py tee|long|hoodie|pants out.npz"""
import sys, math, numpy as np, bpy, time
from numba import njit
from mathutils import Vector
from mathutils.geometry import delaunay_2d_cdt
from skimage.measure import marching_cubes
A = np.array
KIND, OUT = sys.argv[1], sys.argv[2]

# ---------- mannequin (cm, z up, facing -y) ----------
ARM = math.radians(38)
ARMD = A([math.sin(ARM), 0, -math.cos(ARM)])
SH = A([17.6, 0.5, 142.5])
def body():
    x, y, z = np.meshgrid(np.arange(-70, 70, 1.), np.arange(-22, 24, 1.), np.arange(0, 190, 1.), indexing='ij')
    zs = [78, 84, 95, 103, 111, 121, 131, 139, 145, 149, 152, 156, 190]
    a = np.interp(z, zs, [13, 16.6, 17.6, 16.4, 15.2, 15.8, 17.2, 17.4, 15, 10.5, 7, 6, 6])
    b = np.interp(z, zs, [9, 11, 12, 11.2, 10.4, 11, 11.6, 11.2, 9.4, 7.6, 6.5, 6, 6])
    c = np.interp(z, zs, [1, 1.5, 1.5, .8, .3, .2, .2, .8, 1.4, 1.2, .8, .2, 0])
    t = (np.sqrt((x/a)**2+((y-c)/b)**2)-1)*np.minimum(a, b)
    t = np.maximum(t, z-168); t = np.maximum(t, 79-z)
    P = np.stack([x, y, z], -1)
    def cap(p, q, r1, r2):
        p, q = A(p, float), A(q, float); d = q-p; h = np.clip(((P-p)@d)/(d@d), 0, 1)
        return np.linalg.norm(P-p-h[..., None]*d, axis=-1)-(r1+(r2-r1)*h)
    def smin(p, q, k):
        h = np.clip(.5+.5*(q-p)/k, 0, 1); return q+(p-q)*h-k*h*(1-h)
    for s in (1, -1):
        m = A([s, 1, 1]); el = SH+ARMD*29; wr = el+ARMD*26+A([0, -2, 0])
        arm = np.minimum(cap(SH*m, el*m, 6.2, 4.7), cap(el*m, wr*m, 4.7, 3.3))
        t = smin(t, arm, 5)
        leg = np.minimum(cap(A([8.6, 1, 88])*m, A([10.5, .5, 50])*m, 8.8, 6), cap(A([10.5, .5, 50])*m, A([12.5, 2, 6])*m, 6, 4.2))
        t = smin(t, leg, 3)
    if KIND == 'hoodie':
        h = (np.sqrt((x/9.4)**2+((y-0.3)/11.3)**2+((z-165)/12)**2)-1)*8.4
        t = smin(t, h, 5)
    v, f, _, _ = marching_cubes(t, 0)
    g = np.stack(np.gradient(t), -1); n = np.linalg.norm(g, axis=-1)+1e-6
    return v+A([-70, -22, 0]), f[:, ::-1], t/np.clip(n, .3, 3)

# ---------- patterns ----------
def bez(p0, p1, p2, p3, n=40):
    t = np.linspace(0, 1, n)[:, None]; p0, p1, p2, p3 = map(A, (p0, p1, p2, p3))
    return (1-t)**3*p0+3*(1-t)**2*t*p1+3*(1-t)*t*t*p2+t**3*p3
def ln(p, q): return A([p, q], float)
def length(p): return np.linalg.norm(np.diff(p, axis=0), axis=1).sum()
def resample(p, n):
    d = np.r_[0, np.cumsum(np.linalg.norm(np.diff(p, axis=0), axis=1))]; t = np.linspace(0, d[-1], n+1)
    return np.c_[np.interp(t, d, p[:, 0]), np.interp(t, d, p[:, 1])]
panels, seams = {}, []
def panel(name, segs, place, lines=()): panels[name] = dict(segs=segs, place=place, lines=lines)
flip = {}
def sew(a, sa, b, sb, rev=None): seams.append(((a, sa), (b, sb))); flip[a, sa, b, sb] = rev   # rev: None = whichever way round is closer
def flat(y, flip, z0, x0=0, bend=0):
    s = -1 if flip else 1
    return lambda p: np.c_[x0+s*p[:, 0], y+bend*np.abs(p[:, 0])**2/600*(1 if y < 0 else -1), z0+p[:, 1]]

def torso(W, L, HW, sw, sd, ad, nw, nf, nb, z0, lines=()):
    """W half width, L length, HW half hem, sw/sd shoulder tip, ad armhole depth, nw neck half width, nf/nb neck drops"""
    def make(nd, scoop):
        r = [('neckR', bez((0, -nd), (nw*.62, -nd), (nw*.98, -nd*.55), (nw, 0))), ('shR', ln((nw, 0), (sw, -sd))),
             ('armR', bez((sw, -sd), (sw-scoop, -sd-ad*.45), (W-5, -ad-sd*.2), (W, -ad))), ('sideR', ln((W, -ad), (HW, -L)))]
        l = [(k[:-1]+'L', (p*A([-1, 1]))[::-1]) for k, p in r][::-1]
        return r+[('hem', ln((HW, -L), (-HW, -L)))]+l
    panel('front', make(nf, 1.6), flat(-17, False, z0, bend=6), lines); panel('back', make(nb, .8), flat(19, True, z0, bend=6))
    # The back panel is mirrored on the body: its right side is the wearer's... other side.
    for a, b in (('R', 'L'), ('L', 'R')):
        for s in ('sh', 'side'): sew('front', s+a, 'back', s+b)
def sleeve(w, cap, L, hw, R):
    for name, s in (('sleeveL', 1), ('sleeveR', -1)):   # sleeveL is on +x (the wearer's left)
        t = np.linspace(0, 1, 40); cv = lambda x: -cap*(1-np.cos(np.pi*np.abs(x)/w))/2
        xl, xr = np.linspace(-w, 0, 40), np.linspace(0, w, 40)
        def place(p, s=s):
            n = A([math.cos(ARM), 0, math.sin(ARM)]); ph = p[:, 0]/R
            q = SH+n*1.5-ARMD*1.0+(-p[:, 1])[:, None]*ARMD+R*(np.cos(ph)[:, None]*n+np.sin(ph)[:, None]*A([0, s, 0]))
            q[:, 0] *= s; return q
        # seen from outside, u grows to the back on sleeveL and to the front on sleeveR
        panel(name, [('capA', np.c_[xl, cv(xl)]), ('capB', np.c_[xr, cv(xr)]), ('underB', ln((w, -cap), (hw, -L))), ('cuff', ln((hw, -L), (-hw, -L))), ('underA', ln((-hw, -L), (-w, -cap)))], place)
        sew(name, 'underA', name, 'underB')
        f, b = ('capA', 'capB') if s == 1 else ('capB', 'capA')
        sew(name, f, 'front', 'armR' if s == 1 else 'armL'); sew(name, b, 'back', 'armL' if s == 1 else 'armR')
def band(name, circ, h, place, targets, tops=()):
    """closed rib band: bottom edge sewn to targets [(panel, seg, len)], in order round the ring"""
    tot = sum(t[2] for t in targets); segs = []; x = 0; pts = [0]
    for t in targets: x += circ*t[2]/tot; pts.append(x)
    for i, t in enumerate(targets): segs.append((f'b{i}', ln((pts[i], 0), (pts[i+1], 0))))
    segs += [('e1', ln((circ, 0), (circ, h))), ('top', ln((circ, h), (0, h))), ('e0', ln((0, h), (0, 0)))]
    panel(name, segs, place); sew(name, 'e0', name, 'e1')
    for i, t in enumerate(targets): sew(name, f'b{i}', t[0], t[1])
def seglen(p, s): return length(dict(panels[p]['segs'])[s])
def ring(c, ax, u, circ, extra=.4, dirn=1):
    c, ax, u = map(lambda q: A(q, float), (c, ax, u)); v = np.cross(ax, u); R = circ/2/math.pi+extra
    return lambda p: c+p[:, 1:2]*ax*dirn+R*(np.cos(p[:, :1]/circ*2*math.pi)*u+np.sin(p[:, :1]/circ*2*math.pi)*v)

SHRINK = {}
if KIND in ('tee', 'long', 'hoodie'):
    if KIND == 'tee':
        torso(27, 71, 27, 23.5, 5.2, 25, 9.6, 12, 2.6, 153); sleeve(20.5, 12, 23, 18.5, 8.2)
    if KIND == 'long':
        torso(26.5, 70, 26.5, 22.5, 5, 24.5, 9.6, 11.5, 2.6, 153); sleeve(19.5, 13, 60, 11.5, 7.8)
    if KIND == 'hoodie':
        pk = [(-10.5, -40), (10.5, -40), (17, -50), (17, -61), (-17, -61), (-17, -50)]
        torso(30, 62, 28.5, 25, 5, 27, 9, 10, 2.2, 153.6, [(pk[i], pk[(i+1) % 6]) for i in range(6)]); sleeve(22.5, 12, 55, 13.5, 8.6)
    if KIND != 'hoodie':
        tg = [('front', 'neckR'), ('back', 'neckL'), ('back', 'neckR'), ('front', 'neckL')]
        tg = [(a, b, seglen(a, b)) for a, b in tg]; c = sum(t[2] for t in tg)*.93
        band('collar', c, 2, ring((0, -1.5, 149), (0, 0, 1), (0, -1, 0), c), tg)
    if KIND != 'tee':
        circ, h = (18.5, 6) if KIND == 'long' else (20, 7)
        for n, s in (('sleeveL', 1), ('sleeveR', -1)):
            L = -dict(panels[n]['segs'])['cuff'][0, 1]; p = SH+ARMD*(L+3); p = p*A([s, 1, 1]); ax = ARMD*A([s, 1, 1])
            nn = A([-math.cos(ARM)*s, 0, -math.sin(ARM)])
            band('cuff'+n[-1], circ, h, ring(p, ax, nn, circ), [(n, 'cuff', 1)])
    if KIND == 'hoodie':
        c = 92; band('waist', c, 7, ring((0, .5, 153.6-61), (0, 0, -1), (1, 0, 0), c, 1), [('front', 'hem', 1), ('back', 'hem', 1)])
        # hood: two halves, sewn along the top and back; the neck edge joins the neckline
        nf, nb = seglen('front', 'neckR'), seglen('back', 'neckL')
        for n, s in (('hoodL', 1), ('hoodR', -1)):
            H, D = 32.5, 22.5
            bot = bez((0, -1.5), (5, -.2), (nf*.7, .6), (nf, .4)); bot2 = bez((nf, .4), (nf+nb*.4, .1), (nf+nb*.8, 0), (nf+nb, 0))
            crown = np.r_[bez((nf+nb, 0), (nf+nb+2.5, 8), (D+3, 15), (D+.5, 22)), bez((D+.5, 22), (D-2.5, 31), (15, H+1), (3, H-1))[1:]]
            face = bez((3, H-1), (2.6, 22), (2, 8), (0, -1.5))
            m = A([s, 1.]); segs = [('nf', bot), ('nb', bot2), ('crown', crown), ('face', face)]
            # mirrored so that u runs to the viewer's right when seen from outside
            segs = [(k, p*m) for k, p in segs]
            def place(p, s=s): return np.c_[np.full(len(p), s*13.)-s*np.clip(np.abs(p[:, 0]-0*s)-14, 0, 30)*.35, -12.5+s*p[:, 0], 150.5+p[:, 1]]
            panel(n, segs, place)
        sew('hoodL', 'crown', 'hoodR', 'crown')
        for n, a, b in (('hoodL', 'R', 'L'), ('hoodR', 'L', 'R')): sew(n, 'nf', 'front', 'neck'+a, n == 'hoodR'); sew(n, 'nb', 'back', 'neck'+b, n == 'hoodR')
if KIND == 'pants':
    zt, L = 104, 88
    def leg(s, w, cw, rise, dip, hem):   # s: which side x>0 is outer
        return [('waist', ln((-w*.5, -dip), (w*.5, 0))), ('out', bez((w*.5, 0), (w*.5+2, -18), (w*.5+1, -45), (hem*.5, -L))), ('hem', ln((hem*.5, -L), (-hem*.5, -L))),
                ('in', bez((-hem*.5, -L), (-hem*.5-1.5, -60), (-w*.5-cw+2, -40), (-w*.5-cw, -rise))), ('rise', bez((-w*.5-cw, -rise), (-w*.5-cw*.3, -rise+1.2), (-w*.5, -rise+6), (-w*.5, -dip)))]
    for side, s in (('L', 1), ('R', -1)):
        for nm, y, w, cw, r, dip in (('front', -16, 24.5, 5, 29, 1.2), ('back', 18, 26.5, 9.5, 30, -2.5)):
            o = s if nm == 'front' else -s; m = A([o, 1.])
            segs = [(k, p*m) for k, p in leg(1, w, cw, r, dip, 21 if nm == 'front' else 23)]
            panel(nm+side, segs, (lambda y, sg, x0: lambda p: np.c_[x0+sg*p[:, 0], np.full(len(p), y), zt+p[:, 1]])(y, 1 if nm == 'front' else -1, s*12.6))
    for sd in 'LR':
        for k in ('out', 'in'): sew('front'+sd, k, 'back'+sd, k)
    sew('frontL', 'rise', 'frontR', 'rise'); sew('backL', 'rise', 'backR', 'rise')
    c = 80; band('waist', c, 4.5, ring((0, 1, zt+1), (0, 0, 1), (0, -1, 0), c, 1), [('frontL', 'waist', 1), ('backL', 'waist', 1), ('backR', 'waist', 1), ('frontR', 'waist', 1)])
    for sd, s in (('L', 1), ('R', -1)):
        c = 25; band('ankle'+sd, c, 6.5, ring((s*12.6, 1.5, zt-L-2), (0, 0, -1), (-s, 0, 0), c), [('front'+sd, 'hem', 1), ('back'+sd, 'hem', 1)][::-s])

# ---------- triangulate ----------
H = float(sys.argv[3]) if len(sys.argv) > 3 else 1.3
count = {(n, s): max(1, round(length(p)/H)) for n, q in panels.items() for s, p in q['segs']}
for _ in range(4):
    for a, b in seams: count[a] = count[b] = max(count[a], count[b])
V, UV, T, PAN, segidx, off = [], [], [], [], {}, 0
names = list(panels)
for pi, n in enumerate(names):
    q = panels[n]; ring_, loc = [], {}
    for s, p in q['segs']:
        r = resample(p, count[n, s]); i0 = len(ring_); ring_ += list(r[:-1]); loc[s] = (i0, count[n, s])
    N = len(ring_); ring_ = A(ring_); pts = [tuple(p) for p in ring_]; edges = [(i, (i+1) % N) for i in range(N)]
    lp = []
    for a, b in q['lines']:
        k = max(1, round(math.dist(a, b)/H)); r = resample(ln(a, b), k); i0 = len(pts); pts += [tuple(p) for p in r]; lp += list(r); edges += [(i0+i, i0+i+1) for i in range(k)]
    lo, hi = ring_.min(0), ring_.max(0); g = []
    from matplotlib.path import Path as MP  # noqa
    ys = np.arange(lo[1]+H*.5, hi[1], H*.866)
    for j, y in enumerate(ys):
        for x in np.arange(lo[0]+(j % 2)*H/2, hi[0], H): g.append((x, y))
    if g:
        g = A(g); g = g[MP(ring_).contains_points(g)]
        from scipy.spatial import cKDTree
        fine = np.r_[tuple(np.linspace(ring_[i], ring_[(i+1) % N], 4) for i in range(N))]
        if lp: fine = np.r_[fine, A(lp)]
        if len(g): g = g[cKDTree(fine).query(g)[0] > H*.55]
        pts += [tuple(p) for p in g]
    area = np.sum(ring_[:, 0]*np.roll(ring_[:, 1], -1)-np.roll(ring_[:, 0], -1)*ring_[:, 1])
    face = list(range(N)) if area > 0 else list(range(N))[::-1]
    vo, _, fo, ov, _, _ = delaunay_2d_cdt([Vector(p) for p in pts], edges, [face], 1, 1e-5)
    mp = {}
    for i, o in enumerate(ov):
        for k in o: mp[k] = i
    p2 = A([tuple(v) for v in vo])
    V.append(q['place'](p2)); UV.append(p2); T += [[off+i for i in f] for f in fo]; PAN += [pi]*len(p2)
    for s, (i0, c) in loc.items(): segidx[n, s] = [off+mp[(i0+i) % N] for i in range(c+1)]
    off += len(p2)
V, UV, T, PAN = np.concatenate(V), np.concatenate(UV), A(T), A(PAN)
pairs = []
for a, b in seams:
    i, j = segidx[a], segidx[b]
    d1 = np.linalg.norm(V[i]-V[j], axis=1).sum(); d2 = np.linalg.norm(V[i]-V[j[::-1]], axis=1).sum()
    pairs += list(zip(i, j if (d1 <= d2 if flip[a+b] is None else not flip[a+b]) else j[::-1]))
pairs = A([p for p in pairs if p[0] != p[1]]); print(KIND, 'verts', len(V), 'tris', len(T), 'sew', len(pairs))
UB = A([names.index(n) for n in names])

# ---------- simulate: position based, so the seams close slowly and the cloth never passes the mannequin ----------
bv, bf, PHI = body(); ORG = A([-70., -22, 0])
def edges_of(T):
    d = {}
    for t in T:
        for a, b, c in ((t[0], t[1], t[2]), (t[1], t[2], t[0]), (t[2], t[0], t[1])): d.setdefault((min(a, b), max(a, b)), []).append(c)
    return d
E = edges_of(T); e = A(list(E)); rest = np.linalg.norm(UV[e[:, 0]]-UV[e[:, 1]], axis=1)
b = A([v for v in E.values() if len(v) == 2]); brest = np.linalg.norm(UV[b[:, 0]]-UV[b[:, 1]], axis=1)
@njit(cache=True)
def phi(P, F, O):
    x, y, z = P[0]-O[0], P[1]-O[1], P[2]-O[2]
    i, j, k = int(x), int(y), int(z)
    if i < 0 or j < 0 or k < 0 or i >= F.shape[0]-1 or j >= F.shape[1]-1 or k >= F.shape[2]-1: return 9., 0., 0., 0.
    x -= i; y -= j; z -= k; r = 0.; gx = 0.; gy = 0.; gz = 0.
    for a in (0, 1):
        for b in (0, 1):
            for c in (0, 1):
                f = F[i+a, j+b, k+c]; wx = x if a else 1-x; wy = y if b else 1-y; wz = z if c else 1-z
                r += f*wx*wy*wz; gx += f*(1 if a else -1)*wy*wz; gy += f*(1 if b else -1)*wx*wz; gz += f*(1 if c else -1)*wx*wy
    return r, gx, gy, gz
@njit(cache=True)
def solve(X, e, rest, ks, b, brest, kb, pr, g0, F, O, steps, sew, grav, damp, th, mu, iters, pin, pz):
    N = len(X); Q = X.copy()
    for s in range(steps):
        a = min(1., s/sew); gr = grav*min(1., max(0., (s-sew*.8)/(sew*.4)))
        for i in range(N):
            for c in range(3):
                v = (X[i, c]-Q[i, c])*damp
                if v > .5: v = .5
                if v < -.5: v = -.5
                Q[i, c] = X[i, c]; X[i, c] += v
            X[i, 2] -= gr
        for it in range(iters):
            for m, (p, q) in enumerate(pr):
                dx = X[q]-X[p]; d = np.sqrt(dx[0]**2+dx[1]**2+dx[2]**2)+1e-9; L = g0[m]*(1-a)**1.5
                if d > L:
                    k = .5*(d-L)/d
                    for c in range(3): X[p, c] += k*dx[c]; X[q, c] -= k*dx[c]
            for m in range(len(e)):
                p, q = e[m]; dx = X[q]-X[p]; d = np.sqrt(dx[0]**2+dx[1]**2+dx[2]**2)+1e-9
                k = .5*(ks if d > rest[m] else ks*.6)*(d-rest[m])/d
                for c in range(3): X[p, c] += k*dx[c]; X[q, c] -= k*dx[c]
            for m in range(len(b)):
                p, q = b[m]; dx = X[q]-X[p]; d = np.sqrt(dx[0]**2+dx[1]**2+dx[2]**2)+1e-9
                if d < brest[m]:
                    k = .5*kb*(d-brest[m])/d
                    for c in range(3): X[p, c] += k*dx[c]; X[q, c] -= k*dx[c]
            for i in range(N):
                r, gx, gy, gz = phi(X[i], F, O)
                if r < th:
                    n = np.sqrt(gx*gx+gy*gy+gz*gz)+1e-9; w = min(th-r, 1.)/n
                    X[i, 0] += w*gx; X[i, 1] += w*gy; X[i, 2] += w*gz
                    if it == iters-1 and mu > 0:
                        for c in range(3): X[i, c] -= mu*(X[i, c]-Q[i, c])
            for m in range(len(pin)): X[pin[m], 2] += .5*(pz[m]-X[pin[m], 2])
KB, GR, MU, TH = dict(tee=(.05, .010, .25, .5), long=(.06, .010, .25, .5), hoodie=(.3, .012, .25, .9), pants=(.22, .012, .5, .7))[KIND]
PIN = np.where(PAN == names.index('waist'))[0] if KIND in ('pants', 'hoodie') else np.zeros(0, np.int64); PZ = V[PIN, 2].copy()
X = V.copy(); g0 = np.linalg.norm(X[pairs[:, 0]]-X[pairs[:, 1]], axis=1); t0 = time.time()
solve(X, e, rest, 1., b, brest, KB, pairs.astype(np.int64), g0, PHI, ORG, 420, 380, GR*.3, .95, TH, MU*.2, 12, PIN, PZ)
gap = np.linalg.norm(X[pairs[:, 0]]-X[pairs[:, 1]], axis=1)
lab = {}
for (n, k), ix in segidx.items():
    for i in ix: lab.setdefault(i, []).append(n+'.'+k)
for j in np.argsort(-gap)[:6]:
    if gap[j] > 1: print('open', gap[j].round(1), lab[pairs[j][0]], lab[pairs[j][1]], X[pairs[j][0]].round(), X[pairs[j][1]].round())
# weld the seams and let the garment settle as one piece
p = np.arange(len(X))
def find(i):
    while p[i] != i: p[i] = p[p[i]]; i = p[i]
    return i
for a, c in pairs: p[find(a)] = find(c)
root = A([find(i) for i in range(len(X))]); uq, W = np.unique(root, return_inverse=True)
Y = np.zeros((len(uq), 3)); n = np.zeros(len(uq)); np.add.at(Y, W, X); np.add.at(n, W, 1); Y /= n[:, None]
ew = W[e]; E2 = edges_of(W[T])
# bending across the seams too
sb, sr = [], []
P3 = lambda i: X[i]
el0 = {}
for (i, j), r in zip(ew, rest): el0[min(i, j), max(i, j)] = r
for k, v in E2.items():
    if len(v) == 2:
        L = el0[k]
        def h(c):
            a_, b_ = el0[min(k[0], c), max(k[0], c)], el0[min(k[1], c), max(k[1], c)]; x = (a_*a_-b_*b_+L*L)/(2*L); return x, math.sqrt(max(a_*a_-x*x, 0))
        (x1, y1), (x2, y2) = h(v[0]), h(v[1]); sb.append(v); sr.append(math.hypot(x1-x2, y1+y2))
solve(Y, ew, rest, 1., A(sb), A(sr), KB, np.zeros((0, 2), np.int64), np.zeros(0), PHI, ORG, 450, 1, GR, .96, TH, MU, 12, W[PIN], PZ)
el = np.linalg.norm(Y[ew[:, 0]]-Y[ew[:, 1]], axis=1)/rest
print('%.0fs' % (time.time()-t0), 'stretch p1 %.2f p50 %.2f p99 %.2f' % tuple(np.percentile(el, [1, 50, 99])), 'gap', gap.max().round(2), 'z', Y[:, 2].min().round(), Y[:, 2].max().round())
np.savez(OUT, V=Y[W], UV=UV, T=T, PAN=PAN, names=names, pairs=pairs, weld=W, bv=bv, bf=bf, segk=A(['|'.join(k) for k in segidx]), segv=np.array([np.array(v) for v in segidx.values()]+[None], dtype=object)[:-1])
