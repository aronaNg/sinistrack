import { useState } from 'react';
import { useDispatch } from 'react-redux';
import {
  Card,
  Chip,
  IconButton,
  Stack,
  Table,
  TableBody,
  TableCell,
  TableContainer,
  TableHead,
  TableRow,
  Typography,
} from '@mui/material';
import DeleteOutline from '@mui/icons-material/DeleteOutlined';
import DownloadOutlined from '@mui/icons-material/DownloadOutlined';
import ImageOutlined from '@mui/icons-material/ImageOutlined';
import InsertDriveFileOutlined from '@mui/icons-material/InsertDriveFileOutlined';
import PictureAsPdfOutlined from '@mui/icons-material/PictureAsPdfOutlined';
import VisibilityOutlined from '@mui/icons-material/VisibilityOutlined';
import ActionDialog from '../../../components/ActionDialog';
import { useAuth } from '../../../hooks/useAuth';
import { formatDateTime, formatFileSize } from '../../../utils/format';
import { showToast } from '../../ui/uiSlice';
import { DOCUMENT_CATEGORIES } from '../constants';
import { useDeleteDocumentMutation } from '../documentsApi';
import { downloadDocument } from '../documentsClient';
import { canDeleteDocument } from '../permissions';
import ImagePreviewDialog from './ImagePreviewDialog';

function FileIcon({ mimeType }) {
  if (mimeType.startsWith('image/')) return <ImageOutlined color="action" />;
  if (mimeType === 'application/pdf') return <PictureAsPdfOutlined color="action" />;

  return <InsertDriveFileOutlined color="action" />;
}

export default function DocumentList({ documents, claim }) {
  const dispatch = useDispatch();
  const { user } = useAuth();
  const [deleteDocument] = useDeleteDocumentMutation();
  const [filter, setFilter] = useState('');
  const [previewing, setPreviewing] = useState(null);
  const [deleting, setDeleting] = useState(null);
  const [downloadingId, setDownloadingId] = useState(null);

  const categories = [...new Set(documents.map((item) => item.category))];
  const visible = filter ? documents.filter((item) => item.category === filter) : documents;

  const handleDownload = async (item) => {
    setDownloadingId(item.id);

    try {
      await downloadDocument(item);
    } catch (error) {
      dispatch(showToast({ severity: 'error', message: error.message }));
    } finally {
      setDownloadingId(null);
    }
  };

  const confirmDelete = async () => {
    await deleteDocument({ claimId: claim.id, id: deleting.id }).unwrap();

    dispatch(showToast({ severity: 'success', message: 'Document supprimé.' }));
    setDeleting(null);
  };

  return (
    <Card>
      <Stack direction="row" spacing={1} useFlexGap sx={{ p: 2, flexWrap: 'wrap' }}>
        <Chip label="Tous" color={filter === '' ? 'primary' : 'default'} onClick={() => setFilter('')} />
        {categories.map((category) => (
          <Chip
            key={category}
            label={DOCUMENT_CATEGORIES[category] ?? category}
            color={filter === category ? 'primary' : 'default'}
            onClick={() => setFilter(category)}
          />
        ))}
      </Stack>

      <TableContainer>
        <Table size="small" aria-label="Documents du sinistre">
          <TableHead>
            <TableRow>
              <TableCell sx={{ fontWeight: 600 }}>Document</TableCell>
              <TableCell sx={{ fontWeight: 600 }}>Catégorie</TableCell>
              <TableCell sx={{ fontWeight: 600 }}>Taille</TableCell>
              <TableCell sx={{ fontWeight: 600 }}>Déposé par</TableCell>
              <TableCell sx={{ fontWeight: 600 }}>Date</TableCell>
              <TableCell align="right" sx={{ fontWeight: 600 }}>
                Actions
              </TableCell>
            </TableRow>
          </TableHead>

          <TableBody>
            {visible.map((item) => (
              <TableRow key={item.id} hover>
                <TableCell>
                  <Stack direction="row" spacing={1} sx={{ alignItems: 'center' }}>
                    <FileIcon mimeType={item.mime_type} />
                    <Typography variant="body2">{item.original_name}</Typography>
                  </Stack>
                </TableCell>
                <TableCell>
                  <Chip size="small" variant="outlined" label={DOCUMENT_CATEGORIES[item.category] ?? item.category} />
                </TableCell>
                <TableCell sx={{ whiteSpace: 'nowrap' }}>{formatFileSize(item.file_size)}</TableCell>
                <TableCell>{item.uploaded_by?.full_name ?? '—'}</TableCell>
                <TableCell sx={{ whiteSpace: 'nowrap' }}>{formatDateTime(item.created_at)}</TableCell>
                <TableCell align="right" sx={{ whiteSpace: 'nowrap' }}>
                  {item.mime_type.startsWith('image/') && (
                    <IconButton aria-label={`Aperçu de ${item.original_name}`} onClick={() => setPreviewing(item)}>
                      <VisibilityOutlined />
                    </IconButton>
                  )}
                  <IconButton
                    aria-label={`Télécharger ${item.original_name}`}
                    onClick={() => handleDownload(item)}
                    disabled={downloadingId === item.id}
                  >
                    <DownloadOutlined />
                  </IconButton>
                  {canDeleteDocument(user, item, claim) && (
                    <IconButton aria-label={`Supprimer ${item.original_name}`} color="error" onClick={() => setDeleting(item)}>
                      <DeleteOutline />
                    </IconButton>
                  )}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </TableContainer>

      {previewing && <ImagePreviewDialog key={previewing.id} item={previewing} onClose={() => setPreviewing(null)} />}

      {deleting && (
        <ActionDialog
          title="Supprimer le document"
          description={`« ${deleting.original_name} » disparaîtra de la liste. Le fichier reste conservé et la suppression est tracée.`}
          confirmLabel="Supprimer"
          confirmColor="error"
          onConfirm={confirmDelete}
          onClose={() => setDeleting(null)}
        />
      )}
    </Card>
  );
}