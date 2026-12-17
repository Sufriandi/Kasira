import defaultTheme from 'tailwindcss/defaultTheme';

export default {
  content: ['./resources/views/**/*.blade.php', './resources/js/**/*.js'],
  theme: {
    extend: {
      colors: {
        primary: {
          DEFAULT: '#6D2A74',
          hover: '#55205B',
          soft: '#F4EAF5',
          line: '#D9BFDD',
        },
        canvas: '#F6F4F7',
        surface: {
          DEFAULT: '#FFFFFF',
          sunken: '#F1EEF3',
        },
        line: {
          DEFAULT: '#E7E2EA',
          strong: '#8C8193',
        },
        ink: {
          DEFAULT: '#231B27',
          2: '#5F5566',
          3: '#756B7C',
        },
        success: { DEFAULT: '#176B45', bg: '#E3F4EB' },
        danger: { DEFAULT: '#B3261E', bg: '#FCEBEA' },
        warning: { DEFAULT: '#8A5300', bg: '#FFF2D6' },
        info: { DEFAULT: '#1D5C86', bg: '#E5F1F9' },
        'cat-food': { DEFAULT: '#9A3D12', bg: '#FDEDE4' },
        'cat-drink': { DEFAULT: '#0B6466', bg: '#E0F3F3' },
        'cat-staple': { DEFAULT: '#3F4C9A', bg: '#ECEEFA' },
        'cat-other': { DEFAULT: '#9D2458', bg: '#FCE8F0' },
      },
      fontFamily: {
        sans: ['"Plus Jakarta Sans Variable"', ...defaultTheme.fontFamily.sans],
        mono: ['"IBM Plex Mono"', ...defaultTheme.fontFamily.mono],
      },
      borderRadius: {
        sm: '8px',
        md: '12px',
        lg: '16px',
        full: '999px',
      },
      boxShadow: {
        float: '0 8px 24px rgb(35 27 39 / 0.12)',
        overlay: '0 20px 48px rgb(35 27 39 / 0.20)',
      },
      screens: {
        xs: '600px',
        pos: '900px',
      },
    },
  },
};
