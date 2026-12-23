# 3D studio: build files

Nothing here runs on the site. These files make what the theme loads.

## Three.js bundle

`npm ci && npm run build` bundles the parts named in `three.entry.js` into the theme's `assets/js/lib/three.js`.
A new import in `studio-3d.js` must be added to `three.entry.js` first.

## Garments

The four models are our own work: `garments.py` holds sewing patterns in centimetres, sews and drapes them on a
mannequin, and `export.py` writes the GLB file.

```sh
pip install bpy numpy scipy numba scikit-image matplotlib
python garments.py tee out.npz 1.35      # tee, long, hoodie or pants
python export.py tee out.npz ../../wp-content/themes/aniphelia/assets/models/tee.glb
```

What the viewer expects from a model:

- UV coordinates are pattern centimetres, so a 20 cm print is 20 cm on the cloth.
- Vertex colours hold shading, distance to seam, distance to hem, and the kind of part.
- `scenes[0].extras.regions` lists the print areas. Their names and sizes must match `ani_studio_garments()` in the
  plugin's `includes/studio/garments.php`, which is what the server checks orders against.
