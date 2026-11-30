// WebGL2 "glowing threads in clouds" background, ported from the animated-shader-hero
// React component to a framework-free helper. Original shader by Matthias Hurrle (@atzedent).

const VERTEX_SOURCE = `#version 300 es
precision highp float;
in vec4 position;
void main(){gl_Position=position;}`;

const FRAGMENT_SOURCE = `#version 300 es
precision highp float;
out vec4 O;
uniform vec2 resolution;
uniform float time;
#define FC gl_FragCoord.xy
#define T time
#define R resolution
#define MN min(R.x,R.y)
float rnd(vec2 p) {
  p=fract(p*vec2(12.9898,78.233));
  p+=dot(p,p+34.56);
  return fract(p.x*p.y);
}
float noise(in vec2 p) {
  vec2 i=floor(p), f=fract(p), u=f*f*(3.-2.*f);
  float a=rnd(i), b=rnd(i+vec2(1,0)), c=rnd(i+vec2(0,1)), d=rnd(i+1.);
  return mix(mix(a,b,u.x),mix(c,d,u.x),u.y);
}
float fbm(vec2 p) {
  float t=.0, a=1.; mat2 m=mat2(1.,-.5,.2,1.2);
  for (int i=0; i<5; i++) { t+=a*noise(p); p*=2.*m; a*=.5; }
  return t;
}
float clouds(vec2 p) {
  float d=1., t=.0;
  for (float i=.0; i<3.; i++) {
    float a=d*fbm(i*10.+p.x*.2+.2*(1.+i)*p.y+d+i*i+p);
    t=mix(t,d,a);
    d=a;
    p*=2./(i+1.);
  }
  return t;
}
void main(void) {
  vec2 uv=(FC-.5*R)/MN,st=uv*vec2(2,1);
  vec3 col=vec3(0);
  float bg=clouds(vec2(st.x+T*.5,-st.y));
  uv*=1.-.3*(sin(T*.2)*.5+.5);
  for (float i=1.; i<12.; i++) {
    uv+=.1*cos(i*vec2(.1+.01*i, .8)+i*i+T*.5+.1*uv.x);
    vec2 p=uv;
    float d=length(p);
    col+=.00125/d*(cos(sin(i)*vec3(1,2,3))+1.);
    float b=noise(i+p+bg*1.731);
    col+=.002*b/length(max(p,vec2(b*p.x*.02,p.y)));
    col=mix(col,vec3(bg*.25,bg*.137,bg*.05),d);
  }
  // Premultiplied output: dark areas turn transparent so the page background shows through
  vec3 c=clamp(col,0.,1.);
  O=vec4(c,max(c.r,max(c.g,c.b)));
}`;

// Rendered at half the CSS size and 30 fps: it sits behind blurred glass, so detail is not visible anyway
const RENDER_SCALE = 0.5;
const FRAME_MS = 1000 / 30;
const STILL_TIME_MS = 12_000;

function compile(gl: WebGL2RenderingContext, type: number, source: string): WebGLShader | null {
    const shader = gl.createShader(type);
    if (!shader) return null;
    gl.shaderSource(shader, source);
    gl.compileShader(shader);
    if (gl.getShaderParameter(shader, gl.COMPILE_STATUS)) return shader;
    console.error('Shader background compile error:', gl.getShaderInfoLog(shader));
    gl.deleteShader(shader);
    return null;
}

function link(gl: WebGL2RenderingContext): WebGLProgram | null {
    const vs = compile(gl, gl.VERTEX_SHADER, VERTEX_SOURCE);
    const fs = compile(gl, gl.FRAGMENT_SHADER, FRAGMENT_SOURCE);
    const program = gl.createProgram();
    if (!vs || !fs || !program) return null;
    gl.attachShader(program, vs);
    gl.attachShader(program, fs);
    gl.linkProgram(program);
    gl.deleteShader(vs);
    gl.deleteShader(fs);
    if (gl.getProgramParameter(program, gl.LINK_STATUS)) return program;
    console.error('Shader background link error:', gl.getProgramInfoLog(program));
    gl.deleteProgram(program);
    return null;
}

/**
 * Starts drawing into the canvas. Returns a cleanup function, or null when WebGL2 is unavailable
 * (the caller then keeps its CSS fallback). With animate=false a single still frame is drawn.
 */
export function startShaderBackground(canvas: HTMLCanvasElement, animate: boolean): (() => void) | null {
    const gl = canvas.getContext('webgl2', { alpha: true, premultipliedAlpha: true, antialias: false });
    if (!gl) return null;
    const program = link(gl);
    if (!program) return null;

    gl.useProgram(program);
    const buffer = gl.createBuffer();
    gl.bindBuffer(gl.ARRAY_BUFFER, buffer);
    gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, 1, -1, -1, 1, 1, 1, -1]), gl.STATIC_DRAW);
    const position = gl.getAttribLocation(program, 'position');
    gl.enableVertexAttribArray(position);
    gl.vertexAttribPointer(position, 2, gl.FLOAT, false, 0, 0);
    const resolution = gl.getUniformLocation(program, 'resolution');
    const time = gl.getUniformLocation(program, 'time');

    let lastTime = STILL_TIME_MS;
    const draw = (now: number) => {
        lastTime = now;
        gl.clearColor(0, 0, 0, 0);
        gl.clear(gl.COLOR_BUFFER_BIT);
        gl.uniform2f(resolution, canvas.width, canvas.height);
        gl.uniform1f(time, now * 1e-3);
        gl.drawArrays(gl.TRIANGLE_STRIP, 0, 4);
    };

    const resize = () => {
        canvas.width = Math.max(1, Math.floor(window.innerWidth * RENDER_SCALE));
        canvas.height = Math.max(1, Math.floor(window.innerHeight * RENDER_SCALE));
        gl.viewport(0, 0, canvas.width, canvas.height);
        draw(lastTime);
    };

    let frame = 0;
    let previous = -Infinity;
    const loop = (now: number) => {
        frame = requestAnimationFrame(loop);
        if (now - previous < FRAME_MS) return;
        previous = now;
        draw(now);
    };

    resize();
    window.addEventListener('resize', resize);
    if (animate) frame = requestAnimationFrame(loop);

    return () => {
        cancelAnimationFrame(frame);
        window.removeEventListener('resize', resize);
        gl.deleteBuffer(buffer);
        gl.deleteProgram(program);
    };
}
