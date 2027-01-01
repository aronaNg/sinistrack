import { useRef, useState } from 'react';
import { useDispatch } from 'react-redux';
import { Alert, Box, Button, Card, CardContent, Chip, LinearProgress, MenuItem, Stack, TextField, Typography } from '@mui/material';
import UploadFileIcon from '@mui/icons-material/UploadFile';
import { api } from '../../../api';
import { formatFileSize } from '../../../utils/format';
import { showToast } from '../../ui/uiSlice';
import { ACCEPT, validateFile } from '../constants';
import { uploadDocument } from '../documentsClient';

/** Dépôt de plusieurs fichiers dans une même catégorie, envoyés un par un avec une barre de progression. */
export default function DocumentUpload({ claimId, categories }) {
  const dispatch = useDispatch();
  const inputRef = useRef(null);
  const [files, setFiles] = useState([]);
  const [category, setCategory] = useState('');
  const [problems, setProblems] = useState([]);
  const [uploading, setUploading] = useState(false);
  const [progress, setProgress] = useState(0);
  const [current, setCurrent] = useState(null);

  const handlePick = (event) => {
    const picked = Array.from(event.target.files ?? []);
    event.target.value = '';

    const accepted = [];
    const rejected = [];
    picked.forEach((file) => {
      const message = validateFile(file);

      if (message) rejected.push({ name: file.name, message });
      else accepted.push(file);
    });

    setFiles((existing) => [...existing, ...accepted]);
    setProblems(rejected);
  };

  const removeFile = (index) => setFiles((existing) => existing.filter((_file, position) => position !== index));

  const upload = async () => {
    setUploading(true);
    setProblems([]);

    const failed = [];
    let done = 0;

    for (const file of files) {
      setCurrent(file.name);
      setProgress(0);

      try {
        await uploadDocument({ claimId, file, category, onProgress: setProgress });
        done += 1;
      } catch (error) {
        failed.push({ file, message: error.errors?.file?.[0] ?? error.errors?.category?.[0] ?? error.message });
      }
    }

    dispatch(api.util.invalidateTags([{ type: 'Document', id: Number(claimId) }]));
    setFiles(failed.map(({ file }) => file));
    setProblems(failed.map(({ file, message }) => ({ name: file.name, message })));

    if (done > 0) {
      dispatch(showToast({ severity: 'success', message: `${done} document${done > 1 ? 's' : ''} déposé${done > 1 ? 's' : ''}.` }));
    }

    setUploading(false);
    setCurrent(null);
  };

  return (
    <Card>
      <CardContent>
        <Stack spacing={2}>
          <Typography variant="subtitle1" sx={{ fontWeight: 600 }}>
            Déposer des documents
          </Typography>

          {problems.length > 0 && (
            <Alert severity="error">
              <Stack component="ul" sx={{ m: 0, pl: 2 }}>
                {problems.map((problem) => (
                  <li key={`${problem.name}-${problem.message}`}>
                    {problem.name ? `${problem.name} : ` : ''}
                    {problem.message}
                  </li>
                ))}
              </Stack>
            </Alert>
          )}

          <Stack direction={{ xs: 'column', sm: 'row' }} spacing={2}>
            <TextField
              select
              size="small"
              label="Catégorie"
              value={category}
              onChange={(event) => setCategory(event.target.value)}
              disabled={uploading}
              sx={{ minWidth: 240 }}
            >
              {categories.map((option) => (
                <MenuItem key={option.value} value={option.value}>
                  {option.label}
                </MenuItem>
              ))}
            </TextField>

            <input ref={inputRef} type="file" hidden multiple accept={ACCEPT} data-testid="document-input" onChange={handlePick} />
            <Button variant="outlined" startIcon={<UploadFileIcon />} onClick={() => inputRef.current?.click()} disabled={uploading}>
              Choisir des fichiers
            </Button>
          </Stack>

          {files.length > 0 && (
            <Stack direction="row" spacing={1} useFlexGap sx={{ flexWrap: 'wrap' }}>
              {files.map((file, index) => (
                <Chip
                  key={`${file.name}-${index}`}
                  label={`${file.name} (${formatFileSize(file.size)})`}
                  onDelete={uploading ? undefined : () => removeFile(index)}
                />
              ))}
            </Stack>
          )}

          {uploading && (
            <Box>
              <Typography variant="caption" color="text.secondary">
                Envoi de {current}…
              </Typography>
              <LinearProgress variant="determinate" value={progress} />
            </Box>
          )}

          <Stack direction="row" sx={{ alignItems: 'center', justifyContent: 'space-between', flexWrap: 'wrap' }} useFlexGap spacing={1}>
            <Typography variant="caption" color="text.secondary">
              JPEG, PNG, WebP ou PDF, 10 Mo au plus par fichier.
            </Typography>
            <Button variant="contained" onClick={upload} disabled={uploading || files.length === 0 || !category}>
              Déposer
            </Button>
          </Stack>
        </Stack>
      </CardContent>
    </Card>
  );
}